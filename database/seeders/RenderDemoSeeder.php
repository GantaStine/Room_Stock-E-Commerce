<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class RenderDemoSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('render_demo.owner_email');
        $password = config('render_demo.owner_password');

        if (! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false ||
            ! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Render demo owner credentials must be configured with a valid email and a password of at least 12 characters.');
        }

        $this->call(DatabaseSeeder::class);

        $owner = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => 'Demo Owner',
                'password' => $password,
                'role' => 'owner',
            ],
        );

        if ($owner->role !== 'owner') {
            throw new RuntimeException('The configured Render demo owner email already belongs to a non-owner account.');
        }
    }
}
