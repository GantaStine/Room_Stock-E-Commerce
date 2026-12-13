<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RenderDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RenderDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_render_demo_seeder_creates_a_repeatable_owner_and_sample_catalog(): void
    {
        config([
            'render_demo.owner_email' => 'render-demo-owner@example.com',
            'render_demo.owner_password' => 'a-strong-demo-password',
        ]);

        $this->seed(RenderDemoSeeder::class);

        $owner = User::where('email', 'render-demo-owner@example.com')->firstOrFail();
        $originalPasswordHash = $owner->password;

        $this->seed(RenderDemoSeeder::class);

        $this->assertSame('owner', $owner->fresh()->role);
        $this->assertSame($originalPasswordHash, $owner->fresh()->password);
        $this->assertDatabaseHas('branches', ['code' => 'HANDIL']);
        $this->assertDatabaseHas('products', ['slug' => 'jambi-heritage-boxy-tee-240gsm']);
    }
}
