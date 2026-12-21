<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ImportAccounts extends Command
{
    protected $signature = 'accounts:import {file?} {--key-file=}';

    protected $description = 'Restore trusted accounts into an empty users table';

    public function handle(): int
    {
        if (DB::table('users')->exists()) {
            $this->error('Import requires an empty users table. No accounts changed.');

            return self::FAILURE;
        }

        $file = $this->argument('file') ?: $this->ask('Backup file path');
        $keyFile = $this->option('key-file') ?: $this->ask('Recovery key file path');
        try {
            $key = base64_decode(trim(file_get_contents($keyFile)), true);
            $json = (new Encrypter($key, 'AES-256-CBC'))->decryptString(file_get_contents($file));
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            $users = $data['users'];
            if ($data['version'] !== 1 || ! is_array($users) || ! $users) {
                throw new \UnexpectedValueException;
            }

            DB::transaction(function () use ($users) {
                if (DB::table('users')->lockForUpdate()->first()) {
                    throw new \RuntimeException;
                }
                foreach ($users as $user) {
                    $row = Arr::only($user, ExportAccounts::FIELDS);
                    if (count($row) !== count(ExportAccounts::FIELDS) || ! password_get_info($row['password'])['algo']) {
                        throw new \UnexpectedValueException;
                    }
                    DB::table('users')->insert(['approved_by' => null] + $row);
                }
                // An approver can have a higher ID than the approved staff member.
                foreach ($users as $user) {
                    if ($user['approved_by'] !== null) {
                        DB::table('users')->where('id', $user['id'])->update(['approved_by' => $user['approved_by']]);
                    }
                }
            });
        } catch (\Throwable) {
            $this->error('Import failed. Check the backup, recovery key and database. No accounts imported.');

            return self::FAILURE;
        }
        $this->info('Imported '.count($users).' account(s).');

        return self::SUCCESS;
    }
}
