<?php

namespace App\Exceptions;

/**
 * Some tickets a customer picked were booked or sold a moment ago.
 * $keys are the customer page's card keys ("type:number[:series]").
 */
class TicketsTakenException extends BusinessRuleException
{
    /**
     * @param  list<string>  $labels
     * @param  list<string>  $keys
     */
    public function __construct(public readonly array $labels, public readonly array $keys)
    {
        parent::__construct('Just booked by someone else: '.implode(', ', $labels).'. They are removed from your selection. Please pick other numbers.');
    }
}
