<?php

namespace App\Enums;

/** The client's answer to a site visit (`site_visit_responses.decision`). */
enum SiteVisitDecision: string
{
    case Confirmed = 'confirmed';
    case AnotherDate = 'another_date';
}
