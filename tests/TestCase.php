<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    /**
     * Helper untuk login sebagai user dengan role kasir.
     */
    protected function actingAsKasir(?User $user = null): User
    {
        $user = $user ?? User::factory()->create(['role' => 'kasir']);
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * Helper untuk login sebagai user dengan role admin.
     */
    protected function actingAsAdmin(?User $user = null): User
    {
        $user = $user ?? User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($user);

        return $user;
    }
}
