<?php

namespace App\Enums;

/** How a table of a shape is measured (`choices.size_kind`). */
enum SizeKind: string
{
    case Diameter = 'diameter';
    case WidthLength = 'width_length';
}
