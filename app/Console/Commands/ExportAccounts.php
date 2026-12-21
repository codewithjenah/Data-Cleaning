<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;

class ExportAccounts extends Command
{
    protected $signature = 'accounts:export {file?} {--key-file=}';

    protected $description = 'Export login accounts with a separate recovery key';

    public const FIELDS = ['id', 'name', 'email', 'password', 'email_verified_at', 'is_admin',
        'account_status', 'approved_at', 'approved_by', 'created_at', 'updated_at'];

    public function handle(): int
    {
        $name = 'accounts-'.now()->format('Ymd-His');
        $file = $this->argument('file') ?: storage_path("app/private/$name.dcaccounts");
        $home = getenv('USERPROFILE') ?: getenv('HOME');
        $keyFile = $this->option('key-file') ?: "$home/$name.dckey";
        $users = DB::table('users')->select(self::FIELDS)->orderBy('id')->get();
        if ($users->isEmpty()) {
            $this->error('No accounts to export.');

            return self::FAILURE;
        }

        $key = Encrypter::generateKey('AES-256-CBC');
        $payload = (new Encrypter($key, 'AES-256-CBC'))->encryptString(
            json_encode(['version' => 1, 'users' => $users], JSON_THROW_ON_ERROR)
        );
        try {
            $this->saveNew($keyFile, base64_encode($key));
            $this->saveNew($file, $payload);
        } catch (\Throwable) {
            $this->error('Use new writable paths for both files. Keep any newly created key private.');

            return self::FAILURE;
        }
        $this->info("Exported {$users->count()} account(s) to $file");
        $this->line("Keep the recovery key separate: $keyFile");

        return self::SUCCESS;
    }

    private function saveNew(string $path, string $data): void
    {
        $stream = fopen($path, 'xb');
        try {
            chmod($path, 0600);
            if (fwrite($stream, $data) !== strlen($data)) {
                throw new \RuntimeException;
            }
        } finally {
            fclose($stream);
        }
    }
}
