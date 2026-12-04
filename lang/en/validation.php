<?php

declare(strict_types=1);

/*
 * The account forms' field messages, friendlier than the framework's ("Enter your email address",
 * not "The email field is required"): `<field>.<rule>`. `new_password` is the password on the forms
 * that choose one (register, reset, change). Override any line in
 * lang/vendor/account/<locale>/validation.php; a rule without a line here keeps the app's message.
 */
return [
    'name' => [
        'required' => 'Enter your name.',
    ],
    'email' => [
        'required' => 'Enter your email address.',
        'email' => 'Enter an email address like name@example.com.',
    ],
    'phone' => [
        'required' => 'Enter your phone number.',
    ],
    'password' => [
        'required' => 'Enter your password.',
    ],
    'new_password' => [
        'required' => 'Choose a password.',
        'confirmed' => 'The two passwords don\'t match.',
        'min' => 'Use at least :min characters.',
    ],
    'current_password' => [
        'required' => 'Enter your current password.',
    ],
    'code' => [
        'required' => 'Enter the code from the email.',
    ],
    'terms' => [
        'accepted' => 'Tick the box to agree to the terms.',
    ],
    'confirm' => [
        'accepted' => 'Tick the box to confirm.',
    ],
];
