<?php

namespace App\Enums;

/** How a service's question is answered (`detail_fields.answer_type`). */
enum AnswerType: string
{
    case Choice = 'choice';
    case Number = 'number';
    case Text = 'text';
    case Boolean = 'boolean';
}
