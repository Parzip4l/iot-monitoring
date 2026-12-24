<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    public function test_error_pages_use_lrt_branding_and_hide_details(): void
    {
        config(['app.debug' => false]);
        Route::get('/_rusak', fn() => throw new \RuntimeException('rahasia-internal'));

        $this->get('/_rusak')->assertStatus(500)->assertSee('Terjadi kesalahan di server')
            ->assertSee('logo.png')->assertDontSee('rahasia-internal')->assertDontSee('Morvin');
        $this->get('/tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertDontSee('Morvin');
    }
}
