<?php

// Run through setup-xampp.ps1. The administrator password arrives only via stdin.
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__.'/../vendor/autoload.php';

try {
    chdir(dirname(__DIR__));
    $port = (int) $argv[1];
    $admin = $argv[2];
    $password = base64_decode(trim(fgets(STDIN)), true);
    $dsn = "mysql:host=127.0.0.1;port=$port;charset=utf8mb4";
    $db = new PDO($dsn, $admin, $password);
    if ($db->query("SELECT COUNT(*) FROM mysql.db WHERE User = '' AND Db <> 'datacleaning'")->fetchColumn()) {
        fwrite(STDERR, "Warning: global anonymous database grants may give all users extra access. Review mysql.db with the local administrator.\n");
    }
    $env = file_get_contents(is_file('.env') ? '.env' : '.env.example');
    $settings = Dotenv\Dotenv::parse($env);
    if (! empty($settings['DB_URL']) || ! empty($settings['DB_SOCKET'])) {
        throw new RuntimeException('Remove DB_URL and DB_SOCKET overrides first.');
    }
    $username = 'datacleaning_app';
    $host = $db->query('SELECT @@skip_name_resolve')->fetchColumn() ? '127.0.0.1' : 'localhost';
    $account = "'$username'@'$host'";
    $exists = $db->query("SELECT COUNT(*) FROM mysql.user WHERE User='$username'")->fetchColumn();
    $secret = bin2hex(random_bytes(32));
    if ($exists) {
        $secret = $settings['DB_PASSWORD'] ?? '';
        if (($settings['DB_USERNAME'] ?? '') !== $username || ! $secret) {
            throw new RuntimeException('Account already exists. Restore its original local .env credentials before retrying.');
        }
        new PDO($dsn, $username, $secret);
    }

    $values = [
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => $port,
        'DB_DATABASE' => 'datacleaning', 'DB_USERNAME' => $username, 'DB_PASSWORD' => $secret,
    ];
    if (empty($settings['APP_KEY'])) {
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
    }
    foreach ($values as $name => $value) {
        $pattern = '/^[ \t]*'.$name.'[ \t]*=.*$/m';
        $line = "$name=$value";
        $env = preg_match($pattern, $env) ? preg_replace_callback($pattern, fn () => $line, $env) : $env."\n".$line;
    }
    $temp = tempnam(getcwd(), '.env.xampp-');
    if (file_put_contents($temp, $env) !== strlen($env)) {
        throw new RuntimeException('Cannot stage .env.');
    }
    $db->exec('CREATE DATABASE IF NOT EXISTS datacleaning CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    if (! $exists) {
        $db->exec("CREATE USER $account IDENTIFIED BY '$secret'");
        $created = true;
    }
    $db->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON datacleaning.* TO $account");
    new PDO($dsn.';dbname=datacleaning', $username, $secret);
    if (! rename($temp, '.env')) {
        throw new RuntimeException('Cannot replace .env.');
    }
    echo "Local database configured.\n";
} catch (Throwable $e) {
    if (isset($created)) {
        $db->exec("DROP USER $account");
    }
    if (isset($temp) && is_file($temp)) {
        unlink($temp);
    }
    fwrite(STDERR, get_class($e) === RuntimeException::class ? $e->getMessage().PHP_EOL :
        'Local setup failed. Check MySQL, admin credentials and .env. Error code: '.$e->getCode().PHP_EOL);
    exit(1);
}
