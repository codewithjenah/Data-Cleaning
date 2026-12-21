<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('app:make-admin {email}')]
#[Description('Promote an existing account to administrator')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error('No account was found for that email address.');

            return self::FAILURE;
        }

        $user->forceFill([
            'is_admin' => true,
            'account_status' => 'approved',
            'approved_at' => $user->approved_at ?? now(),
            'approved_by' => null,
        ])->save();

        $this->info("{$user->email} is now an administrator.");

        return self::SUCCESS;
    }
}
