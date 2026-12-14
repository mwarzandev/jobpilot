<?php

namespace App\Services;

use RuntimeException;

/** Gemini is overloaded, rate-limited or timed out: worth retrying another model. */
class GeminiBusyException extends RuntimeException {}
