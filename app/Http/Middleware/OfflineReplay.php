<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Something saved while the browser was offline, sent in now.
 *
 * The browser keeps a form it could not send (public/sw.js) and sends it
 * again later with two headers: X-Offline-Ref, its own id for that entry,
 * and X-Offline-At, when it was really made. Here that send is:
 *
 *  - booked once: the same entry sent twice (a reply lost on a bad line,
 *    two tabs at once) gets the first answer back and changes nothing;
 *  - dated when it was made: the app runs the request as at that moment,
 *    so "dated today" rules and default dates follow the real day of entry.
 *    No older than OFFLINE_DAYS; never in the future;
 *  - answered in JSON, whatever the controller did (a redirect with errors,
 *    a page, a JSON reply), so the browser knows whether it was accepted and,
 *    if not, why. The flash messages meant for a page are taken back, so they
 *    do not pop up on the next page the user opens.
 *
 * Requests without the header pass straight through.
 */
class OfflineReplay
{
    public const OFFLINE_DAYS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $ref = (string) $request->header('X-Offline-Ref', '');
        if ($ref === '' || $request->isMethod('GET')) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9-]{8,64}$/', $ref)) {
            return $this->answer(['ok' => false, 'message' => __('This offline entry cannot be read.')], 422);
        }

        $key = 'offline-replay:'.(Auth::id() ?? 'guest').':'.$ref;
        if ($done = Cache::get($key)) {
            return $this->answer($done + ['duplicate' => true], 200);
        }

        $at = $this->madeAt($request->header('X-Offline-At'));
        if ($at === false) {
            return $this->answer(['ok' => false, 'message' => __('This entry was made offline more than :days days ago. Enter it again.', ['days' => self::OFFLINE_DAYS])], 422);
        }

        $lock = Cache::lock($key.':lock', 120);
        if (! $lock->get()) {
            // The same entry is being booked right now (another tab): try again shortly.
            return $this->answer(['ok' => false, 'busy' => true, 'message' => __('Already being sent.')], 409);
        }

        try {
            if ($done = Cache::get($key)) {
                return $this->answer($done + ['duplicate' => true], 200);
            }
            if ($at) {
                Carbon::setTestNow($at);
                CarbonImmutable::setTestNow($at->toImmutable());
            }
            try {
                $response = $next($request);
            } finally {
                Carbon::setTestNow();
                CarbonImmutable::setTestNow();
            }

            [$result, $status] = $this->outcome($request, $response);
            if ($result['ok']) {
                Cache::put($key, $result, now()->addDays(self::OFFLINE_DAYS * 2));
            }

            return $this->answer($result, $status);
        } finally {
            $lock->release();
        }
    }

    /** When the entry was made: null = now, false = too old to take. */
    protected function madeAt($header)
    {
        if (blank($header)) {
            return null;
        }
        try {
            $at = is_numeric($header) ? Carbon::createFromTimestampMs((int) $header) : Carbon::parse($header);
        } catch (\Throwable $e) {
            return null;
        }
        $at = $at->setTimezone(config('app.timezone'));
        if ($at->isFuture()) {
            return null;
        }

        return $at->lt(now()->subDays(self::OFFLINE_DAYS)) ? false : $at;
    }

    /** Whatever the app answered, as [accepted?, message, errors] and a status. */
    protected function outcome(Request $request, Response $response)
    {
        $status = $response->getStatusCode();
        $session = $request->hasSession() ? $request->session() : null;
        $flash = $session ? ['message' => $session->get('message'), 'type' => $session->get('alert-type'), 'errors' => $session->get('errors')] : [];
        // These were for the page the form would have gone back to; the user is not on it.
        $session?->forget(['errors', 'message', 'alert-type', '_old_input']);

        if ($status === 419 || $status === 401) {
            return [['ok' => false, 'auth' => true, 'message' => __('Signed out. Sign in again to send what was saved offline.')], 401];
        }

        if ($response instanceof RedirectResponse) {
            $to = parse_url($response->getTargetUrl(), PHP_URL_PATH) ?: '/';
            if (in_array(rtrim($to, '/'), ['/login', ''], true) && ! Auth::check()) {
                return [['ok' => false, 'auth' => true, 'message' => __('Signed out. Sign in again to send what was saved offline.')], 401];
            }
            $errors = $flash['errors'] ?? null;
            $messages = $errors ? collect($errors->getBags())->flatMap(fn ($bag) => $bag->all())->unique()->values()->all() : [];
            if ($messages) {
                return [['ok' => false, 'message' => $messages[0], 'errors' => $messages], 422];
            }
            if (in_array($flash['type'] ?? null, ['error', 'danger'], true)) {
                return [['ok' => false, 'message' => (string) $flash['message'], 'errors' => [(string) $flash['message']]], 422];
            }

            return [['ok' => true, 'message' => $flash['message'] ?? null], 200];
        }

        $json = $response instanceof JsonResponse ? $response->getData(true) : null;
        if ($status < 300) {
            return [['ok' => true, 'message' => is_array($json) ? ($json['message'] ?? null) : null], 200];
        }
        if (in_array($status, [403, 404, 405, 409, 422], true)) {
            $messages = is_array($json) && isset($json['errors']) ? collect($json['errors'])->flatten()->unique()->values()->all() : [];
            $message = $messages[0] ?? (is_array($json) ? ($json['message'] ?? null) : null)
                ?: ($status === 403 ? __('You are not allowed to do this.') : __('This entry was not accepted.'));

            return [['ok' => false, 'message' => $message, 'errors' => $messages ?: [$message]], $status === 409 ? 422 : $status];
        }

        // A fault on the server: the browser tries again later.
        return [['ok' => false, 'retry' => true, 'message' => __('The server had a problem. It will be sent again.')], 503];
    }

    protected function answer(array $result, int $status)
    {
        return response()->json($result, $status, ['X-Offline-Replay' => '1']);
    }
}
