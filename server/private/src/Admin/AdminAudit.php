<?php
declare(strict_types=1);

namespace BlackBox\Server\Admin;

use BlackBox\Server\Db;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Security\Audit;

/** Admin: the audit log with filters, export (CSV/JSON) and removing old entries. */
final class AdminAudit
{
    private const PAGE_SIZE = 100;
    private const EXPORT_MAX = 200000;
    private const PURGE_BATCH = 5000;

    public function __construct(private readonly Admin $admin, private readonly Db $db, private readonly Audit $audit)
    {
    }

    public function routes(Router $r): void
    {
        $r->get('/admin/audit', fn(Request $q) => $this->list($q));
        $r->get('/admin/audit/export', fn(Request $q) => $this->export($q));
        $r->post('/admin/audit/purge', fn(Request $q) => $this->purge($q));
    }

    private function list(Request $request): Response
    {
        $this->admin->requireAdmin($request);
        $filters = $this->filters($request);
        [$where, $params] = $this->where($filters);
        $page = $request->queryInt('page', 1, 1, 100000);
        $total = (int)$this->db->value("SELECT COUNT(*) FROM audit_log WHERE $where", $params);
        return $this->admin->page('admin/audit', [
            'title' => 'Audit log',
            'filters' => $filters,
            'entries' => $this->db->all("SELECT * FROM audit_log WHERE $where ORDER BY id DESC LIMIT ? OFFSET ?", [...$params, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE]),
            'actions' => array_column($this->db->all('SELECT DISTINCT action FROM audit_log ORDER BY action'), 'action'),
            'total' => $total,
            'all' => (int)$this->db->value('SELECT COUNT(*) FROM audit_log'),
            'oldest' => $this->db->value('SELECT MIN(at) FROM audit_log'),
            'page' => $page,
            'pages' => max(1, (int)ceil($total / self::PAGE_SIZE)),
            'exportQuery' => http_build_query(array_filter($filters, fn($v) => $v !== '')),
        ]);
    }

    /** Streams the entries that match the filters (oldest first) as CSV or JSON. */
    private function export(Request $request): Response
    {
        $admin = $this->admin->requireAdmin($request);
        $filters = $this->filters($request);
        [$where, $params] = $this->where($filters);
        $format = $request->queryString('format') === 'json' ? 'json' : 'csv';
        $rows = $this->db->all(
            "SELECT id, at, actor, action, target, details, ip FROM audit_log WHERE $where ORDER BY id LIMIT " . self::EXPORT_MAX,
            $params,
        );
        $this->audit->log((string)$admin['username'], 'audit.export', $format, count($rows) . ' entries' . $this->describe($filters), $request->ip);

        $name = 'blackbox-audit-' . gmdate('Ymd-His') . '.' . $format;
        if ($format === 'json') {
            $body = (string)json_encode(array_map(fn(array $r) => ['id' => (int)$r['id']] + $r, $rows), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $type = 'application/json; charset=utf-8';
        } else {
            $out = fopen('php://temp', 'w+');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel reads å, ä, ö right
            fputcsv($out, ['id', 'at_utc', 'actor', 'action', 'target', 'details', 'ip'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, array_map(self::csvSafe(...), array_values($r)), ',', '"', '');
            }
            rewind($out);
            $body = (string)stream_get_contents($out);
            fclose($out);
            $type = 'text/csv; charset=utf-8';
        }
        return new Response(200, $body, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Removes entries older than a date. First a confirmation with the count, then (with the admin's password)
     * the removal in batches. The removal itself is logged, so it is never lost.
     */
    private function purge(Request $request): Response
    {
        $admin = $this->admin->requireAdmin($request, post: true);
        $session = $this->admin->session();
        $before = $request->formString('before');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $before) || strtotime($before . ' 00:00:00 UTC') === false) {
            $session->flash('error', 'Pick a date.');
            return $this->admin->redirect('/admin/audit');
        }
        if (strtotime($before . ' 00:00:00 UTC') > time()) {
            $session->flash('error', 'Pick today or a date in the past.');
            return $this->admin->redirect('/admin/audit');
        }
        $cutoff = $before . ' 00:00:00.000';
        $count = (int)$this->db->value('SELECT COUNT(*) FROM audit_log WHERE at < ?', [$cutoff]);

        if ($request->formString('step') !== 'remove') {
            return $this->admin->page('admin/audit_purge', [
                'title' => 'Remove old entries', 'before' => $before, 'count' => $count,
                'exportQuery' => http_build_query(['before' => $before]),
            ]);
        }
        if (!password_verify($request->formString('password'), (string)$admin['password_hash'])) {
            $session->flash('error', 'Your password is wrong. Nothing was removed.');
            return $this->admin->redirect('/admin/audit');
        }
        $removed = 0;
        do {
            $batch = $this->db->run('DELETE FROM audit_log WHERE at < ? ORDER BY id LIMIT ' . self::PURGE_BATCH, [$cutoff])->rowCount();
            $removed += $batch;
        } while ($batch === self::PURGE_BATCH);
        $this->audit->log((string)$admin['username'], 'audit.purge', "before $before", "$removed entries removed", $request->ip);
        $session->flash('success', "$removed entries older than $before were removed.");
        return $this->admin->redirect('/admin/audit');
    }

    /** @return array{from: string, to: string, before: string, actor: string, action: string, q: string} */
    private function filters(Request $request): array
    {
        $date = static fn(string $v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        return [
            'from' => $date($request->queryString('from')),
            'to' => $date($request->queryString('to')),
            'before' => $date($request->queryString('before')),
            'actor' => mb_substr($request->queryString('actor'), 0, 80),
            'action' => mb_substr($request->queryString('action'), 0, 60),
            'q' => mb_substr($request->queryString('q'), 0, 100),
        ];
    }

    /** @param array<string, string> $f @return array{string, list<string>} */
    private function where(array $f): array
    {
        $where = ['1 = 1'];
        $params = [];
        if ($f['from'] !== '') {
            $where[] = 'at >= ?';
            $params[] = $f['from'] . ' 00:00:00';
        }
        if ($f['to'] !== '') {
            $where[] = 'at < ? + INTERVAL 1 DAY';
            $params[] = $f['to'] . ' 00:00:00';
        }
        if ($f['before'] !== '') {
            $where[] = 'at < ?';
            $params[] = $f['before'] . ' 00:00:00';
        }
        if ($f['actor'] !== '') {
            $where[] = 'actor LIKE ?';
            $params[] = '%' . addcslashes($f['actor'], '%_\\') . '%';
        }
        if ($f['action'] !== '') {
            $where[] = 'action = ?';
            $params[] = $f['action'];
        }
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $where[] = '(actor LIKE ? OR target LIKE ? OR details LIKE ? OR ip LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        return [implode(' AND ', $where), $params];
    }

    /** @param array<string, string> $filters */
    private function describe(array $filters): string
    {
        $set = array_filter($filters, fn($v) => $v !== '');
        return $set === [] ? '' : ' (' . implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($set), $set)) . ')';
    }

    /** Stops spreadsheet formula injection: text starting with = + - @ is prefixed with '. */
    private static function csvSafe(mixed $value): string
    {
        $value = (string)$value;
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
