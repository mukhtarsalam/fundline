<?php

session_start();
require_once("includes/functions.php");
require_once("includes/security.php");
require_once("includes/db_cons.php");
$errors = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && (isset($_POST['register']) || isset($_POST['login_user']) || isset($_POST['reset-password']) || isset($_POST['new_password']))
    && !fundline_csrf_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('The form has expired. Reload the page and try again.');
}
$username = "";
$name = "";
$email = "";
$contact = "";
$password = "";
$password1 = "";
$password2 = "";

// connect to database
$db = mysqli_connect($servername, $db_user, $db_password, $database);
//registration
if (isset($_POST['register'])) {
    //receive all input value from
    $username = mysqli_real_escape_string($db, $_POST['username']);
    $name = mysqli_real_escape_string($db, $_POST['name']);
    $email = mysqli_real_escape_string($db, $_POST['email']);
    $contact = mysqli_real_escape_string($db, $_POST['contact']);
    $password1 = is_string($_POST['password1'] ?? null) ? $_POST['password1'] : '';
    $password2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
    $txref = "rave" . uniqid();
    $role = "user";

    //form validation
    //by adding (array_push()) corresponding error unto $errors array
    if (empty($username)) {
        array_push($errors, "Username is required!");
    }
    if (empty($name)) {
        array_push($errors, "Full Name is required!");
    }
    if (empty($email)) {
        array_push($errors, "email is required!");
    }
    if (empty($contact)) {
        array_push($errors, "Phone Number is required!");
    }

    if (empty($password1)) {
        array_push($errors, "Password is required!");
    }

    if ($password1 != $password2) {
        array_push($errors, "The two passwords do not match!");
    }
    //first check the database to make sure a user does not alredy exist with the same username or email
    $user_check_query = "SELECT * FROM users WHERE username='$username' OR email='$email' LIMIT 1";
    $result = mysqli_query($db, $user_check_query);
    $user = mysqli_fetch_assoc($result);
    if ($user) { // if user exists
        if ($user['username'] === $username) {
            array_push($errors, "Username already exists");
        }

        if ($user['email'] === $email) {
            array_push($errors, "email already exists");
        }
    }
    if (count($errors) == 0) {
        //encrypt the password before saving into database
        $password = fundline_hash_password($password1);
        $query = "INSERT INTO `users` (`id`, `username`, `name`, `email`, `contact`, `txref`, `password`, `role`)
                  VALUES (NULL, '{$username}', '{$name}', '{$email}', '{$contact}', '{$txref}', '{$password}', '{$role}')";
        if (mysqli_query($db, $query)) {
            $curl = curl_init();

            $customer_email = $_POST['email'];
            $amount = 2000;
            $currency = "NGN";
            $PBFPubKey = "FLWPUBK-0b278a109cecdfc33d50941e88cd1d2d-X";
            $redirect_url = "http://localhost/wecon/status.php"; //Set your own redirect URL


            curl_setopt_array($curl, array(
                CURLOPT_URL => "https://api.ravepay.co/flwv3-pug/getpaidx/api/v2/hosted/pay",
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => "POST",
                CURLOPT_POSTFIELDS => json_encode([
                    'amount' => $amount,
                    'customer_email' => $customer_email,
                    'currency' => $currency,
                    'txref' => $txref,
                    'PBFPubKey' => $PBFPubKey,
                    'redirect_url' => $redirect_url,
                ]),
                CURLOPT_HTTPHEADER => [
                    "content-type: application/json",
                    "cache-control: no-cache"
                ],
            ));
            $response = curl_exec($curl);
            $err = curl_error($curl);
            if ($err) {
                //there was an error contacting the rave API
                die('Curl returned error:' . $err);
            }
            $transaction = json_decode($response);

            if (!$transaction->data && !$transaction->data->link) {
                // there was an error from the API
                print_r('API returned error: ' . $transaction->message);
            }
            // redirect to page so user can pay
            header('Location: ' . $transaction->data->link);
        }
    }
}
if (isset($_GET['token'])) {
    $_SESSION['token'] = mysqli_real_escape_string($db, $_GET['token']);
}

// Login accepts verified legacy hashes and upgrades them after successful authentication.
if (isset($_POST['login_user'])) {
    $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if ($username === '' || $password === '') {
        $errors[] = 'Username and password are required';
    } else {
        try {
            $user = fundline_authenticate($db, $username, $password);
            if ($user === null) {
                $errors[] = 'Wrong username/password combination';
            } else {
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                foreach (['id' => 'user_id', 'username' => 'username', 'name' => 'name', 'contact' => 'contact', 'email' => 'email'] as $field => $key) {
                    $_SESSION[$key] = $user[$field];
                }
                header('Location: dashboard.php', true, 303);
                exit;
            }
        } catch (mysqli_sql_exception $error) {
            $errors[] = 'Sign-in is temporarily unavailable.';
        }
    }
}
/*
  Accept email of user whose password is to be reset
  Send email to user to reset their password
*/
if (isset($_POST['reset-password'])) {
    $email = mysqli_real_escape_string($db, $_POST['email']);
    // ensure that the user exists on our system
    $query = "SELECT email FROM users WHERE email='$email'";
    $results = mysqli_query($db, $query);

    if (empty($email)) {
        array_push($errors, "Your email is required");
    } else if (mysqli_num_rows($results) <= 0) {
        array_push($errors, "Sorry, no user exists on our system with that email");
    }
    // generate a unique random token of length 100
    $token = bin2hex(random_bytes(50));

    if (count($errors) == 0) {
        // store token in the password-reset database table against the user's email
        $sql = "INSERT INTO password_resets(email, token) VALUES ('$email', '$token')";
        $results = mysqli_query($db, $sql);

        // Send email to user with the token in a link they can click on
        $to = $email;
        $subject = "Reset your password on examplesite.com";
        $msg = "Hi there, click on this <a href=\"localhost/peakvest/new_pass.php?token=" . $token . "\">link</a> to reset your password on our site";
        $msg = wordwrap($msg, 70);
        $headers = "From: info@examplesite.com";
        mail($to, $subject, $msg, $headers);
        header('location: pending.php?email=' . $email);
    }
}

// Store a modern hash and consume the reset token after a successful reset.
if (isset($_POST['new_password'])) {
    $new_pass = is_string($_POST['new_pass'] ?? null) ? $_POST['new_pass'] : '';
    $new_pass_c = is_string($_POST['new_pass_c'] ?? null) ? $_POST['new_pass_c'] : '';
    $token = is_string($_SESSION['token'] ?? null) ? $_SESSION['token'] : '';
    if ($new_pass === '' || $new_pass_c === '') $errors[] = 'Password is required';
    if ($new_pass !== $new_pass_c) $errors[] = 'Passwords do not match';
    if (!$errors) {
        try {
            if (fundline_reset_password($db, $token, $new_pass)) {
                unset($_SESSION['token']);
                session_regenerate_id(true);
                header('Location: login.php', true, 303);
                exit;
            }
            $errors[] = 'The reset link is invalid or has already been used.';
        } catch (mysqli_sql_exception $error) {
            $errors[] = 'Password reset is temporarily unavailable.';
        }
    }
}
