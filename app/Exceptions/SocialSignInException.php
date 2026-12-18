<?php

namespace App\Exceptions;

use RuntimeException;

/** Signing in with an outside account cannot go on; the message says why. */
class SocialSignInException extends RuntimeException {}
