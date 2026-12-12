<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class CreateRoomstockStaff extends Command
{
    protected $signature = 'roomstock:create-staff {email}';

    protected $description = 'Create a Roomstock owner or branch admin account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $validator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama staf'));
        if ($name === '') {
            $this->error('Nama staf wajib diisi.');

            return self::FAILURE;
        }
        $role = $this->choice('Peran staf', ['owner', 'branch_admin'], 'owner');
        $branchId = null;
        if ($role !== 'owner') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            if ($branches->isEmpty()) {
                $this->error('Buat data cabang terlebih dahulu dengan menjalankan db:seed.');

                return self::FAILURE;
            }
            $branch = $this->choice('Cabang', $branches->pluck('name')->all());
            $branchId = $branches->firstWhere('name', $branch)->id;
        }

        $password = $this->secret('Kata sandi (minimal 8 karakter)');
        if (strlen((string) $password) < 8) {
            $this->error('Kata sandi harus memiliki minimal 8 karakter.');

            return self::FAILURE;
        }
        if ($password !== $this->secret('Ulangi kata sandi')) {
            $this->error('Konfirmasi kata sandi tidak cocok.');

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'branch_id' => $branchId,
        ]);
        $this->info("Akun {$role} berhasil dibuat untuk {$email}.");

        return self::SUCCESS;
    }
}
