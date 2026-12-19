<?php

namespace App\Enums;

/** A kind of chat (`conversations.type`). */
enum ConversationType: string
{
    /** A client and the Regray team. One per client. */
    case Team = 'team';

    /** The client, Sales and the draftsman of an inquiry. The lead owner only reads it. */
    case Inquiry = 'inquiry';

    /** Two staff members. */
    case Staff = 'staff';
}
