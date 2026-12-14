<?php

namespace App\Console\Commands;

use App\Messaging\BrokerPengadaan;
use App\Models\Barang;
use App\Models\PesananWa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;

class KonsumenPesananWhatsApp extends Command
{
    protected $signature = 'wa:proses-pesanan {--timeout=10 : Batas waktu tunggu pesan (detik)}';

    protected $description = 'Consumer antrean wa.pesanan-antrean: memproses pesanan online WhatsApp secara asinkron (reservasi stok & konfirmasi)';

    public function handle(): int
    {
        $this->info('Memulai Consumer Bot WhatsApp (antrean: wa.pesanan-antrean)...');

        $koneksi = BrokerPengadaan::koneksi();
        $channel = $koneksi->channel();
        BrokerPengadaan::siapkanTopologi($channel);

        $prosesPesan = function (AMQPMessage $msg): void {
            $data = json_decode($msg->body, true);
            $payload = is_array($data) ? $data : [];
            $type = $msg->get('type');
            $routingKey = $msg->getRoutingKey();
            $pesananIdLog = is_scalar($payload['pesanan_wa_id'] ?? null) ? (string) $payload['pesanan_wa_id'] : 'tidak_diketahui';

            $this->info('--------------------------------------------------');
            $this->info("[BOT WHATSAPP WORKER] Menerima event: {$type} (Key: {$routingKey})");

            $hasil = $this->prosesEventPesanan($payload);

            if ($hasil['hasil'] === 'tidak_ditemukan') {
                $this->error("Pesanan WA ID {$pesananIdLog} tidak ditemukan.");
            } elseif ($hasil['hasil'] === 'dilewati') {
                $this->line("  [SKIP] Pesanan WA {$hasil['nomor_pesanan_wa']} dilewati karena sudah berstatus '{$hasil['status_pesanan']}'.");
            } elseif ($hasil['hasil'] === 'diproses') {
                $this->line("  [SUKSES] Pesanan WA {$hasil['nomor_pesanan_wa']} berhasil direservasi stok & diubah ke status 'diproses'.");
            } else {
                $this->warn("  [BATAL] Stok tidak mencukupi untuk pesanan WA {$hasil['nomor_pesanan_wa']}.");
            }

            $msg->ack();
        };

        $channel->basic_consume('wa.pesanan-antrean', '', false, false, false, false, $prosesPesan);

        $timeout = (int) $this->option('timeout');
        $mulai = time();

        while ($channel->is_consuming() && (time() - $mulai) < $timeout) {
            try {
                $channel->wait(null, false, 1);
            } catch (AMQPTimeoutException) {
                // Timeout per detik
            }
        }

        $channel->close();
        $koneksi->close();

        $this->info('Consumer Bot WhatsApp selesai.');

        return Command::SUCCESS;
    }

    /**
     * Memproses satu payload event pesanan WhatsApp secara idempoten.
     *
     * @param  array<string, mixed>  $data
     * @return array{hasil: 'diproses'|'dibatalkan'|'dilewati'|'tidak_ditemukan', nomor_pesanan_wa: ?string, status_pesanan: ?string}
     */
    public function prosesEventPesanan(array $data): array
    {
        $pesananId = $data['pesanan_wa_id'] ?? null;

        if (! is_numeric($pesananId)) {
            return [
                'hasil' => 'tidak_ditemukan',
                'nomor_pesanan_wa' => null,
                'status_pesanan' => null,
            ];
        }

        return DB::transaction(function () use ($pesananId, $data): array {
            $pesananWa = PesananWa::where('id', (int) $pesananId)->lockForUpdate()->first();

            if (! $pesananWa) {
                return [
                    'hasil' => 'tidak_ditemukan',
                    'nomor_pesanan_wa' => null,
                    'status_pesanan' => null,
                ];
            }

            if ($pesananWa->status !== 'pending') {
                return [
                    'hasil' => 'dilewati',
                    'nomor_pesanan_wa' => $pesananWa->nomor_pesanan_wa,
                    'status_pesanan' => $pesananWa->status,
                ];
            }

            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            $stokCukup = $items !== [];

            foreach ($items as $it) {
                $sku = is_array($it) ? ($it['sku'] ?? null) : null;
                $qty = is_array($it) ? (int) ($it['qty'] ?? 0) : 0;

                if (! is_string($sku) || $qty <= 0) {
                    $stokCukup = false;
                    break;
                }

                $barang = Barang::where('sku', $sku)->lockForUpdate()->first();
                if (! $barang || $barang->stok < $qty) {
                    $stokCukup = false;
                    break;
                }
            }

            if ($stokCukup) {
                foreach ($items as $it) {
                    Barang::where('sku', $it['sku'])->decrement('stok', (int) $it['qty']);
                }

                $pesananWa->status = 'diproses';
                $pesananWa->save();

                return [
                    'hasil' => 'diproses',
                    'nomor_pesanan_wa' => $pesananWa->nomor_pesanan_wa,
                    'status_pesanan' => $pesananWa->status,
                ];
            }

            $pesananWa->status = 'dibatalkan';
            $pesananWa->save();

            return [
                'hasil' => 'dibatalkan',
                'nomor_pesanan_wa' => $pesananWa->nomor_pesanan_wa,
                'status_pesanan' => $pesananWa->status,
            ];
        });
    }
}
