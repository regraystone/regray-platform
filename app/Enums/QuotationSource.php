<?php

namespace App\Enums;

/** How a quotation was made (`quotations.source`): priced on the page, or a finished file. An AI draft comes with the AI assistant. */
enum QuotationSource: string
{
    case Form = 'form';
    case Upload = 'upload';
}
