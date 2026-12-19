<?php
declare(strict_types=1);

namespace BlackBox\Server\Site;

use BlackBox\Server\Account\WebAuth;
use BlackBox\Server\Api\Api;
use BlackBox\Server\Db;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Settings;
use BlackBox\Server\View;

/**
 * The landing page (/) and the web game. Every game page (/play, /play/...) is the same shell
 * (templates/site/app.php) that loads the JavaScript in public/assets/js; the leaderboards in it read the public
 * API, so they need no sign-in.
 */
final class Site
{
    /** Paths of the game pages (the JavaScript router knows them too, in app.js). */
    private const PAGES = ['/play', '/play/game', '/play/{code}', '/editor', '/editor/{id}', '/library', '/library/{id}', '/leaderboards', '/settings', '/guide', '/rewards', '/puzzles'];

    public function __construct(
        private readonly Db $db,
        private readonly View $view,
        private readonly WebAuth $auth,
        private readonly Settings $settings,
        private readonly string $basePath,
    ) {
    }

    public function routes(Router $r): void
    {
        $r->get('/', fn(Request $q) => $this->landing($q));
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

    /** The front page: what BlackBox is, pictures of the game, live numbers and the best players. */
    private function landing(Request $request): Response
    {
        $accounts = $this->settings->accountsAvailable();
        $user = $accounts ? $this->auth->current($request) : null;
        $numbers = null;
        $top = [];
        try {
            $numbers = $this->db->one(
                "SELECT (SELECT COUNT(*) FROM games) AS games, (SELECT COUNT(*) FROM scores) AS plays,
                        (SELECT COUNT(DISTINCT player_id) FROM scores) AS players,
                        (SELECT COUNT(*) FROM scores WHERE outcome = 'Solved') AS solved",
            );
            $top = Api::playerStandings($this->db, 5);
        } catch (\PDOException) {
            // The page still works without the numbers.
        }
        $response = Response::html($this->view->render('site/landing', [
            'user' => $user,
            'accounts' => $accounts,
            'registrationOpen' => $accounts && $this->settings->bool(Settings::REGISTRATION_OPEN),
            'numbers' => $numbers,
            'top' => $top,
            'year' => gmdate('Y'),
        ]));
        $response->headers['Cache-Control'] = $user === null ? 'public, max-age=300' : 'private, no-store';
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
