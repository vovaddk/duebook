<?php

return [
    'greeting' => 'Hello,',
    'invitation' => [
        'subject' => 'Join :company in Duebook', 'body' => ':name invites you to work with the invoices of :company.',
        'action' => 'Accept the invitation', 'note' => 'The link works for 7 days. If you did not expect this email, ignore it.',
    ],
    'password' => [
        'subject' => 'Choose a new password for Duebook', 'body' => 'Someone asked for a new password for your account.',
        'action' => 'Choose a new password', 'note' => 'The link works for :minutes minutes. If it was not you, ignore this email: your password stays the same.',
    ],
    'reminder' => [
        'subject_before' => 'Invoice :number is due on :date', 'subject_after' => 'Invoice :number is overdue',
        'before' => 'A reminder that :amount for invoice :number is due on :date.',
        'after' => 'We have not yet received :amount for invoice :number, which was due on :date.',
        'action' => 'View the invoice', 'note' => 'If you have already paid, please ignore this email.',
        'reference' => 'Please put the invoice number in the payment description.',
    ],
];
