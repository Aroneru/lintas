<?php

namespace App\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Auth;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * What people see when something fails: a page in their own language that says
 * what they can do, or, when it was a form, the form with a message.
 */
class ErrorPage
{
    /** Errors with their own texts, errors.*_title and errors.*_text. */
    private const STATUSES = [403, 404, 413, 419, 429, 500, 503];

    public function __invoke(ExceptionResponse $error): Response
    {
        $request = $error->request;
        $answer = $error->response;
        $status = $answer->getStatusCode();

        $wasSaving = $request->inertia() && ! $request->isMethodSafe() && $request->hasSession();
        $developerWantsDetails = $status === 500 && config('app.debug');

        if ($wasSaving && $error->exception instanceof AuthenticationException) {
            // Or someone would press Save and be on the login page without knowing why.
            $this->say('errors.401_text');
        }

        // Redirects can be exceptions too, for example to the login page.
        if ($status < 400 || $request->expectsJson() || $developerWantsDetails) {
            return $answer;
        }

        if (! in_array($status, self::STATUSES, true)) {
            $status = $status < 500 ? 404 : 500;
        }

        try {
            if ($wasSaving) {
                // With an error, or the form would think that it was saved.
                return back(303)->withErrors(['server' => $this->say("errors.{$status}_text")]);
            }

            $page = $error
                ->render('error', ['status' => $status, 'signedIn' => Auth::hasUser(), 'locale' => app()->getLocale()])
                ->toResponse($request);

            if ($answer->headers->has('Retry-After')) {
                $page->headers->set('Retry-After', $answer->headers->get('Retry-After'));
            }

            return $page;
        } catch (Throwable $failure) {
            // Laravel's own plain page is better than no page.
            report($failure);

            return $answer;
        }
    }

    /** Tells on the next page that nothing was saved, and why. */
    private function say(string $reason): string
    {
        $message = __('errors.not_saved').' '.__($reason);
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $message;
    }
}
