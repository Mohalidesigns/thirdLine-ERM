<?php

namespace App\Models\Pra;

use RuntimeException;

/** Raised when something tries to change a locked final PRA assessment or its findings. */
class AssessmentIsLocked extends RuntimeException {}
