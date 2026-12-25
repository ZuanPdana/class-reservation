<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/** Raised when another booking already holds part of the requested interval. */
class SlotConflictException extends ValidationException {}
