<?php

namespace App\Enums;

/** The owner's decision on a quotation (`quotation_approvals.decision`). */
enum QuotationDecision: string
{
    case Approved = 'approved';
    case Returned = 'returned';
}
