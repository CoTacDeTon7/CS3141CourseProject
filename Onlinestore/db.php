<?php

function connectDB(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $configFile = getenv('DB_CONFIG_FILE');
    if ($configFile === false || $configFile === '') {
        $configFiles = [
            '/local/my_web_files/maseitz/db.ini',
            dirname(__DIR__) . DIRECTORY_SEPARATOR . 'db.ini',
        ];

        foreach ($configFiles as $candidate) {
            if (is_readable($candidate)) {
                $configFile = $candidate;
                break;
            }
        }
    }

    if ($configFile === false || $configFile === '' || !is_readable($configFile)) {
        throw new RuntimeException(
            'Database config is unreadable.'
        );
    }

    $config = parse_ini_file($configFile, false, INI_SCANNER_RAW);
    if ($config === false
        || !isset($config['dsn'], $config['username'])
        || !array_key_exists('password', $config)
        || $config['dsn'] === ''
        || $config['username'] === ''
    ) {
        throw new RuntimeException(
            'Check database configuration.'
        );
    }

    $connection = new PDO($config['dsn'], $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

function authenticateUser(string $username, string $password, string $role): ?array
{
    if ($role === 'customer') {
        $statement = connectDB()->prepare(
            'SELECT customer_id AS user_id, username, password_hash AS stored_password,
                    0 AS password_reset
             FROM customers
             WHERE username = :username'
        );
    } elseif ($role === 'employee') {
        $statement = connectDB()->prepare(
            'SELECT employee_id AS user_id, username, password AS stored_password,
                    password_reset
             FROM employee
             WHERE username = :username'
        );
    } else {
        return null;
    }

    $statement->execute(['username' => $username]);
    $account = $statement->fetch();
    $passwordHash = hash('sha256', $password);

    if (!$account || !hash_equals((string)$account['stored_password'], $passwordHash)) {
        return null;
    }

    return [
        'user_id' => (int)$account['user_id'],
        'username' => $account['username'],
        'role' => $role,
        'password_reset' => (bool)$account['password_reset'],
    ];
}

function registerCustomer(
    string $username,
    string $password,
    string $firstName,
    string $lastName,
    string $email,
    string $shippingAddress
): int {
    $connection = connectDB();
    $connection->beginTransaction();
    try {
        $customerId = (int)$connection->query(
            'SELECT COALESCE(MAX(customer_id), 0) + 1 FROM customers FOR UPDATE'
        )->fetchColumn();
        $statement = $connection->prepare(
            'INSERT INTO customers
                (customer_id, username, password_hash, first_name, last_name, email, shipping_address)
             VALUES
                (:customer_id, :username, :password_hash, :first_name, :last_name, :email, :shipping_address)'
        );
        $statement->execute([
            'customer_id' => $customerId,
            'username' => $username,
            'password_hash' => hash('sha256', $password),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'shipping_address' => $shippingAddress,
        ]);
        $connection->commit();
        return $customerId;
    } catch (Throwable $e) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $e;
    }
}

function changeUserPassword(
    string $role,
    int $userId,
    string $currentPassword,
    string $newPassword
): bool {
    if ($role === 'customer') {
        $table = 'customers';
        $idColumn = 'customer_id';
        $passwordColumn = 'password_hash';
    } elseif ($role === 'employee') {
        $table = 'employee';
        $idColumn = 'employee_id';
        $passwordColumn = 'password';
    } else {
        return false;
    }

    $connection = connectDB();
    $statement = $connection->prepare(
        "SELECT {$passwordColumn} FROM {$table} WHERE {$idColumn} = :user_id"
    );
    $statement->execute(['user_id' => $userId]);
    $storedHash = $statement->fetchColumn();

    if ($storedHash === false || !hash_equals((string)$storedHash, hash('sha256', $currentPassword))) {
        return false;
    }

    if ($role === 'employee') {
        $statement = $connection->prepare(
            'UPDATE employee SET password = :password, password_reset = 0
             WHERE employee_id = :user_id'
        );
    } else {
        $statement = $connection->prepare(
            'UPDATE customers SET password_hash = :password
             WHERE customer_id = :user_id'
        );
    }
    $statement->execute([
        'password' => hash('sha256', $newPassword),
        'user_id' => $userId,
    ]);

    return $statement->rowCount() === 1;
}
