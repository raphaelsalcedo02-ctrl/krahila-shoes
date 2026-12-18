<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/auth.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $fullNameInput = getStringInput($_POST, 'full_name');
        $emailInput = getStringInput($_POST, 'email');
        $passwordInput = getStringInput($_POST, 'password');
        $fullName = $fullNameInput === null ? '' : trim($fullNameInput);
        $email = $emailInput === null ? '' : trim($emailInput);
        $password = $passwordInput ?? '';

        if (
            $fullNameInput === null ||
            $emailInput === null ||
            $passwordInput === null ||
            $fullName === '' ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($password) < 8
        ) {
            $error = 'Enter your name, a valid email, and a password with at least 8 characters.';
        } else {
            try {
                $result = registerUser($email, $password, $fullName);

                if (
                    $result['status'] >= 200 &&
                    $result['status'] < 300 &&
                    !empty($result['data']['id'])
                ) {
                    $success = 'Registration successful! Please check your email if confirmation is required.';
                } else {
                    $error = $result['data']['msg']
                        ?? $result['data']['message']
                        ?? 'Registration failed. Please try again.';
                }
            } catch (Throwable $e) {
    error_log('KRAHILA Registration Error: ' . $e->getMessage());
    $error = 'Unable to connect. Please try again.';
}
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | KRAHILA</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f3f3f3;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .register-container {
            background: white;
            width: 100%;
            max-width: 440px;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 5px 25px rgba(0,0,0,0.08);
        }

        .logo {
            text-align: center;
            font-size: 30px;
            font-weight: bold;
            letter-spacing: 3px;
            margin-bottom: 10px;
        }

        .subtitle {
            text-align: center;
            color: #777;
            margin-bottom: 30px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 15px;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #171717;
            color: white;
            border: none;
            border-radius: 7px;
            font-size: 16px;
            cursor: pointer;
        }

        .error, .success {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .error {
            background: #ffe8e8;
            color: #a00000;
        }

        .success {
            background: #e6f7e9;
            color: #17652b;
        }

        .back-link {
            text-align: center;
            margin-top: 22px;
        }

        a {
            color: #171717;
        }
    </style>
</head>

<body>

<div class="register-container">

    <div class="logo">KRAHILA</div>
    <p class="subtitle">Create your customer account.</p>

    <?php if ($error !== ''): ?>
        <div class="error"><?= escapeOutput($error) ?></div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="success"><?= escapeOutput($success) ?></div>
    <?php endif; ?>

    <form method="POST" action="register.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput(generateCsrfToken()) ?>"
        >

        <label for="full_name">Full Name</label>
        <input
            type="text"
            id="full_name"
            name="full_name"
            placeholder="Enter your full name"
            required
        >

        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            placeholder="Enter your email"
            required
        >

        <label for="password">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            placeholder="At least 8 characters"
            minlength="8"
            required
        >

        <button type="submit">Create Account</button>

    </form>

    <div class="back-link">
        Already have an account? <a href="login.php">Log in</a>
        <br><br>
        <a href="index.php">Back to Homepage</a>
    </div>

</div>

</body>
</html>
