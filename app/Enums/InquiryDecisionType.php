<?php

namespace App\Enums;

/** Marketing's decision on an inquiry (`inquiry_decisions.decision`). */
enum InquiryDecisionType: string
{
    case Qualified = 'qualified';
    case Lost = 'lost';
}
