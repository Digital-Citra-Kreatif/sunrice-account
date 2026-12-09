<?php

declare(strict_types=1);

return [
    'trouble' => 'If the ":action" button doesn\'t work, copy this address into your browser:',
    // The frame of every email (x-sunrice-mail::layout): the footer's links, a marketing email's unsubscribe link.
    'frame' => [
        'website' => 'Website',
        'account' => 'My account',
        'unsubscribe' => 'Unsubscribe',
    ],
    // Customer emails open with the first name (0.3.10, AccountEmail::hello()).
    'hello' => 'Hi :name,',
    'hello_anonymous' => 'Hi there,',
    'welcome' => [
        'subject' => 'Welcome to :site',
        'greeting' => 'Welcome to :site',
        'intro' => 'Your account on :site is ready. You can sign in any time with this email address.',
        'action' => 'Open my account',
    ],
    'staff_registration' => [
        'subject' => 'New customer on :site: :name',
        'heading' => 'New customer account',
        'intro' => ':name just created an account on :site.',
        'details' => ':name (:email)',
        'name' => 'Name',
        'email' => 'Email',
        'when' => 'Signed up',
        'how' => 'How',
        'via' => [
            'form' => 'Registration form',
            'code' => 'Sign-in code',
            'google' => 'Google',
        ],
        'action' => 'View customer',
    ],
    'staff_deletion' => [
        'subject' => 'Account deletion request on :site: :name',
        'heading' => 'Account deletion request',
        'intro' => ':name asked to delete their account on :site.',
        'details' => ':name (:email). Handle it in the admin.',
        'name' => 'Name',
        'email' => 'Email',
        'when' => 'Asked',
        'next' => 'Handle it in the admin: Delete removes the account\'s personal data.',
        'action' => 'Open the account',
    ],
];
