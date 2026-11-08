<?php
declare(strict_types=1);

namespace BlackBox\Server\Site;

use BlackBox\Server\Api\Api;
use BlackBox\Server\Db;
use BlackBox\Server\Game\Layout;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\View;

/** The public, read-only leaderboard pages. */
final class Site
{
    private const PAGE_SIZE = 12;

    public function __construct(private readonly Db $db, private readonly View $view)
    {
    }

    public function routes(Router $r): void
    {
        $r->get('/', fn(Request $q) => $this->home($q));
        $r->get('/game/{code}', fn(Request $q, array $a) => $this->game($q, $a['code']));
    }

    private function home(Request $request): Response
    {
        $order = $request->queryString('order') === 'time' ? 'time' : 'points';
        $search = mb_substr($request->queryString('q'), 0, 60);
        $page = $request->queryInt('page', 1, 1, 10000);

        $where = "EXISTS (SELECT 1 FROM scores s WHERE s.game_code = g.code AND s.outcome = 'Solved')";
        $params = [];
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where .= " AND (g.name LIKE ? OR g.code LIKE ? OR EXISTS (
                SELECT 1 FROM scores s JOIN players p ON p.id = s.player_id WHERE s.game_code = g.code AND p.name LIKE ?))";
            array_push($params, $like, '%' . addcslashes(strtoupper(str_replace('-', '', $search)), '%_\\') . '%', $like);
        }
        $total = (int)$this->db->value("SELECT COUNT(*) FROM games g WHERE $where", $params);
        $games = $this->db->all(
            "SELECT g.*, (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code) AS plays,
                    (SELECT MAX(added_at) FROM scores s WHERE s.game_code = g.code) AS last_played
             FROM games g WHERE $where ORDER BY last_played DESC LIMIT ? OFFSET ?",
            [...$params, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE],
        );
        foreach ($games as &$game) {
            $game['top'] = Api::topScores($this->db, (string)$game['code'], $order, 10);
        }
        unset($game);

        return Response::html($this->view->render('site/home', [
            'title' => 'Leaderboards',
            'order' => $order,
            'search' => $search,
            'page' => $page,
            'pages' => max(1, (int)ceil($total / self::PAGE_SIZE)),
            'total' => $total,
            'games' => $games,
            'standings' => Api::playerStandings($this->db, 20),
        ], 'site/layout'));
    }

    private function game(Request $request, string $code): Response
    {
        $layout = Layout::tryParse($code);
        $game = $layout === null ? null : $this->db->one(
            "SELECT g.*, p.name AS creator_name, (SELECT COUNT(*) FROM scores s WHERE s.game_code = g.code) AS plays
             FROM games g LEFT JOIN players p ON p.id = g.created_by WHERE g.code = ?",
            [$layout->code()],
        );
        if ($game === null) {
            throw HttpError::notFound('Game not found');
        }
        return Response::html($this->view->render('site/game', [
            'title' => (string)$game['name'],
            'game' => $game,
            'byPoints' => Api::topScores($this->db, (string)$game['code'], 'points', 10),
            'byTime' => Api::topScores($this->db, (string)$game['code'], 'time', 10),
        ], 'site/layout'));
    }
}
