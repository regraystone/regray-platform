<?php

namespace App\Enums;

/** Where a service's question is answered (`detail_fields.scope`). */
enum QuestionScope: string
{
    /** On each stone row, such as its finish. */
    case Stone = 'stone';

    /** Once for the project, such as a table's shape. */
    case Project = 'project';
}
