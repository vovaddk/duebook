<?php

namespace App\Enums;

enum ReminderStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';

    /** Every attempt failed before the mail server accepted the message. */
    case Failed = 'failed';

    /** The worker died while sending, so the email may or may not have left. A person decides. */
    case Uncertain = 'uncertain';

    /** Nothing to send: the debt was settled first or the customer has no email address. */
    case Skipped = 'skipped';
}
