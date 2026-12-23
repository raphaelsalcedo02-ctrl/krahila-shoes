
<?php

require_once __DIR__ . '/../app/session.php';
require_once __DIR__ . '/../app/security.php';
require_once __DIR__ . '/../app/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Invalid request. Please refresh the page.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Please enter a valid email and password.';
        } else {
            try {
                $result = loginUser($email, $password);

                if (
                    $result['status'] >= 200 &&
                    $result['status'] < 300 &&
                    is_array($result['data']) &&
                    !empty($result['data']['access_token'])
                ) {
                    if (createUserSession($result['data'])) {
                        $role = getCurrentUser()['role'] ?? '';
                        $destination = match ($role) {
                            'admin','manager'=>'management/index.php',
                            'sales'=>'management/operations.php?module=sales',
                            'inventory'=>'management/operations.php?module=inventory',
                            default=>'index.php'
                        };
                        header('Location: ' . $destination);
                        exit;
                    }

                    $error = 'Login failed. Please try again.';
                } else {
                    $error = $result['data']['msg']
                        ?? $result['data']['message']
                        ?? 'Login failed. Please check your credentials.';
                }
            } catch (Throwable $e) {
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
    <title>Login | KRAHILA</title>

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

        .login-container {
            background: #fff;
            width: 100%;
            max-width: 420px;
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

        button:hover {
            background: #333;
        }

        .error {
            background: #ffe8e8;
            color: #a00000;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 20px;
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

<div class="login-container">

    <div class="logo">KRAHILA</div>
    <p class="subtitle">Welcome back. Please log in.</p>

    <?php if ($error !== ''): ?>
        <div class="error">
            <?= escapeOutput($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="login.php">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= escapeOutput(generateCsrfToken()) ?>"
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
            placeholder="Enter your password"
            required
        >

        <button type="submit">Log In</button>

    </form>

    <div class="back-link">
        <a href="index.php">Back to Homepage</a>
    </div>

</div>

</body>
</html>
