<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A shop rule was broken (closed draw, ticket already held, etc.).
 * The message is safe to show to staff as-is.
 */
class BusinessRuleException extends RuntimeException {}
