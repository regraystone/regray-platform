<?php

namespace App\Enums;

/** The client's answer to a quotation (`quotation_responses.decision`). */
enum QuotationResponseDecision: string
{
    case Approved = 'approved';
    case Changes = 'changes';
    case Declined = 'declined';
}
