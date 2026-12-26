<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Away message
    |--------------------------------------------------------------------------
    |
    | A client who writes outside business hours (App\Support\BusinessHours)
    | gets one automatic reply in that chat for each closed stretch. On unless
    | MESSAGE_AWAY_REPLY is false. The tests turn it off, so they do not change
    | with the time they run at; the tests of the reply turn it back on.
    |
    */

    'away_reply' => (bool) env('MESSAGE_AWAY_REPLY', true),

];
