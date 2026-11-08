<?php
declare(strict_types=1);

namespace BlackBox\Server\Site;

use BlackBox\Server\Account\WebAuth;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Settings;
use BlackBox\Server\View;

/**
 * The web game. Every game page is the same shell (templates/site/app.php) that loads the JavaScript in
 * public/assets/js; the leaderboards in it read the public API, so they need no sign-in.
 */
final class Site
{
    /** Paths of the game pages (the JavaScript router knows them too, in app.js). */
    private const PAGES = ['/', '/play', '/play/{code}', '/editor', '/editor/{id}', '/library', '/library/{id}', '/leaderboards', '/settings'];

    public function __construct(
        private readonly View $view,
        private readonly WebAuth $auth,
        private readonly Settings $settings,
        private readonly string $basePath,
    ) {
    }

    public function routes(Router $r): void
    {
        foreach (self::PAGES as $page) {
            $r->get($page, fn(Request $q) => $this->shell($q));
        }
        // The old public leaderboard pages.
        $r->get('/game/{code}', fn(Request $q, array $a) => $this->oldGamePage($a['code']));
    }

    private function shell(Request $request): Response
    {
        $accounts = $this->settings->accountsAvailable();
        $user = $accounts ? $this->auth->current($request) : null;
        if ($user !== null && $this->auth->needs2faSetup($user)) {
            // The admin requires 2FA: set it up first (the account pages explain why).
            return Response::redirect($this->basePath . '/account/2fa');
        }
        $session = $this->auth->session();
        $boot = [
            'base' => $this->basePath,
            'accounts' => $accounts,
            'registrationOpen' => $accounts && $this->settings->bool(Settings::REGISTRATION_OPEN),
            'user' => $user === null ? null : [
                'userId' => $user['id'], 'username' => $user['username'], 'playerId' => $user['player_id'],
            ],
            'csrf' => $session->isStarted() ? $session->csrf() : '',
            'musicTracks' => self::musicTracks(),
        ];
        $response = Response::html($this->view->render('site/app', [
            'boot' => $boot,
            'endedBecause' => $this->auth->endedBecause(),
        ]));
        $response->headers['Cache-Control'] = 'no-store';
        return $response;
    }

    private function oldGamePage(string $code): Response
    {
        $layout = Layout::tryParse($code);
        return Response::redirect($this->basePath . ($layout === null ? '/leaderboards' : '/play/' . $layout->code()), 301);
    }

    /** MP3 files in public/assets/sounds/musik (copied there from the app's Sounds/musik folder). @return list<string> */
    private static function musicTracks(): array
    {
        $dir = defined('BLACKBOX_PUBLIC') ? BLACKBOX_PUBLIC . '/assets/sounds/musik' : '';
        if ($dir === '' || !is_dir($dir)) {
            return [];
        }
        $tracks = array_map('basename', glob($dir . '/*.mp3') ?: []);
        sort($tracks);
        return array_values(array_filter($tracks, fn(string $t) => preg_match('/^[A-Za-z0-9._ -]+\.mp3$/', $t) === 1));
    }
}
