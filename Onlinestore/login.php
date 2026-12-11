<?php
session_start();
require_once __DIR__ . '/db.php';

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function postValue(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : '';
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$action = $_GET['action'] ?? 'login';
if (!is_string($action) || !in_array($action, ['login', 'register', 'change_password'], true)) {
    $action = 'login';
}

$message = $_SESSION['auth_message'] ?? null;
unset($_SESSION['auth_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = postValue('csrf_token');

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $message = ['error', 'Session expired. Please try again.'];
    } elseif (isset($_POST['logout'])) {
        session_unset();
        session_destroy();
        header('Location: cust_main.php');
        exit();
    } elseif ((isset($_POST['login']) || isset($_POST['register']))
        && isset($_SESSION['user_id'], $_SESSION['role'])
    ) {
        if ($_SESSION['role'] === 'employee' && !empty($_SESSION['password_reset'])) {
            header('Location: ./login.php?action=change_password');
        } else {
            header('Location: ' . ($_SESSION['role'] === 'employee' ? 'emp_main.php' : 'cust_main.php'));
        }
        exit();
    } elseif (isset($_POST['login'])) {
        $account = authenticateUser(
            trim(postValue('username')),
            postValue('password'),
            postValue('role')
        );

        if ($account === null) {
            $message = ['error', 'Incorrect username or password.'];
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $account['user_id'];
            $_SESSION['username'] = $account['username'];
            $_SESSION['role'] = $account['role'];
            $_SESSION['password_reset'] = $account['password_reset'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            if ($account['role'] === 'employee' && $account['password_reset']) {
                header('Location: ./login.php?action=change_password');
            } elseif ($account['role'] === 'employee') {
                header('Location: emp_main.php');
            } else {
                header('Location: cust_main.php');
            }
            exit();
        }
    } elseif (isset($_POST['register'])) {
        $username = trim(postValue('username'));
        $firstName = trim(postValue('first_name'));
        $lastName = trim(postValue('last_name'));
        $email = trim(postValue('email'));
        $address = trim(postValue('shipping_address'));
        $password = postValue('password');

        if ($username === '' || $firstName === '' || $lastName === ''
            || $email === '' || $address === '' || $password === ''
        ) {
            $message = ['error', 'Complete all fields to register.'];
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = ['error', 'Enter a valid email address.'];
        } elseif (strlen($password) < 8) {
            $message = ['error', 'Password must be at least 8 characters.'];
        } elseif ($password !== postValue('confirm_password')) {
            $message = ['error', 'Passwords do not match.'];
        } else {
            try {
                registerCustomer($username, $password, $firstName, $lastName, $email, $address);
                $_SESSION['auth_message'] = ['ok', 'Account created. You can now log in.'];
                header('Location: ./login.php');
                exit();
            } catch (PDOException $exception) {
                if ($exception->getCode() !== '23000') {
                    throw $exception;
                }
                $message = ['error', 'That username or email is already in use.'];
            }
        }
    } elseif (isset($_POST['change_password'])) {
        $currentPassword = postValue('current_password');
        $newPassword = postValue('new_password');

        if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
            $message = ['error', 'Log in before changing your password.'];
        } elseif (strlen($newPassword) < 8) {
            $message = ['error', 'New password must be at least 8 characters.'];
        } elseif ($newPassword !== postValue('confirm_password')) {
            $message = ['error', 'New passwords do not match.'];
        } elseif ($newPassword === $currentPassword) {
            $message = ['error', 'Choose a different new password.'];
        } elseif (!changeUserPassword(
            $_SESSION['role'],
            (int)$_SESSION['user_id'],
            $currentPassword,
            $newPassword
        )) {
            $message = ['error', 'Current password is incorrect.'];
        } else {
            $_SESSION['password_reset'] = false;
            session_regenerate_id(true);

            if ($_SESSION['role'] === 'employee') {
                header('Location: emp_main.php');
            } else {
                $_SESSION['msg'] = ['ok', 'Password changed.'];
                header('Location: cust_main.php');
            }
            exit();
        }
    }
}

if (isset($_SESSION['user_id'], $_SESSION['role'])) {
    if ($_SESSION['role'] === 'employee' && !empty($_SESSION['password_reset'])
        && $action !== 'change_password'
    ) {
        header('Location: ./login.php?action=change_password');
        exit();
    }
    if (in_array($action, ['login', 'register'], true)) {
        header('Location: ' . ($_SESSION['role'] === 'employee' ? 'emp_main.php' : 'cust_main.php'));
        exit();
    }
} elseif ($action === 'change_password') {
    $_SESSION['auth_message'] = ['error', 'Log in before changing your password.'];
    header('Location: ./login.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $action === 'register' ? 'Register' : ($action === 'change_password' ? 'Change password' : 'Login') ?> | Husky Store</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<header>
    <a class="brand" href="cust_main.php">Husky Store</a>
    <nav><a href="cust_main.php">Shop</a></nav>
</header>
<main>
    <?php if ($message): ?>
        <p class="msg <?= h($message[0]) ?>"><?= h($message[1]) ?></p>
    <?php endif; ?>

    <?php if ($action === 'register'): ?>
        <h1>Create an account</h1>
        <form class="box" method="post" action="./login.php?action=register">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <label>Username
                <input type="text" name="username" maxlength="50" autocomplete="username" required>
            </label>
            <label>First name
                <input type="text" name="first_name" maxlength="50" autocomplete="given-name" required>
            </label>
            <label>Last name
                <input type="text" name="last_name" maxlength="50" autocomplete="family-name" required>
            </label>
            <label>Email
                <input type="email" name="email" maxlength="100" autocomplete="email" required>
            </label>
            <label>Shipping address
                <input type="text" name="shipping_address" maxlength="100" autocomplete="street-address" required>
            </label>
            <label>Password (at least 8 characters)
                <input type="password" name="password" minlength="8" autocomplete="new-password" required>
            </label>
            <label>Confirm password
                <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            </label>
            <button type="submit" name="register">Create account</button>
            <a class="button secondary" href="./login.php">Cancel</a>
        </form>

    <?php elseif ($action === 'change_password'): ?>
        <h1>Change password</h1>
        <form class="box" method="post" action="./login.php?action=change_password">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <label>Current password
                <input type="password" name="current_password" autocomplete="current-password" required>
            </label>
            <label>New password (at least 8 characters)
                <input type="password" name="new_password" minlength="8" autocomplete="new-password" required>
            </label>
            <label>Confirm new password
                <input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required>
            </label>
            <button type="submit" name="change_password">Update password</button>
            <?php if ($_SESSION['role'] === 'customer'): ?>
                <a class="button secondary" href="cust_main.php">Cancel</a>
            <?php endif; ?>
        </form>

    <?php else: ?>
        <h1>Log in</h1>
        <form class="box" method="post" action="./login.php">
            <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
            <label>Account type
                <select name="role" required>
                    <option value="customer">Customer</option>
                    <option value="employee">Employee</option>
                </select>
            </label>
            <label>Username
                <input type="text" name="username" autocomplete="username" required>
            </label>
            <label>Password
                <input type="password" name="password" autocomplete="current-password" required>
            </label>
            <button type="submit" name="login">Log in</button>
            <a class="button secondary" href="./login.php?action=register">Create account</a>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
