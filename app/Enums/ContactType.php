<?php

namespace App\Enums;

/** A way to reach a client (`client_contacts.type`). */
enum ContactType: string
{
    case Phone = 'phone';
    case Email = 'email';
}
