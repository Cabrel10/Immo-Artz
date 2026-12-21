<?php
namespace Tests;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

final class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_starts(): void
    {
        $this->getJson('/up')->assertOk();
        $this->getJson('/')->assertOk()->assertJsonPath('name', 'IMMO API');
    }

    public function test_guest_cannot_read_favorites(): void
    {
        $this->getJson('/api/favorites')->assertUnauthorized();
    }

    public function test_login_requires_credentials(): void
    {
        $this->postJson('/api/login', [])->assertUnprocessable();
    }
}
