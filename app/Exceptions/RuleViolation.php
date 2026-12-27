<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * A business rule said no. Carries a translation key, so the person sees a sentence they can
 * act on, and never reaches the error log: it is an expected outcome, not a fault.
 */
class RuleViolation extends RuntimeException
{
    /** @param array<string, string|int> $replace */
    public function __construct(public readonly string $rule, public readonly array $replace = [])
    {
        parent::__construct($rule);
    }

    public function report(): bool
    {
        // Returning true tells Laravel the exception has been dealt with and need not be logged.
        return true;
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = __("rules.{$this->rule}", $this->replace);

        if ($request->expectsJson()) {
            return new JsonResponse(['message' => $message, 'errors' => ['rule' => [$message]]], 422);
        }

        return back()->withErrors(['rule' => $message]);
    }
}
