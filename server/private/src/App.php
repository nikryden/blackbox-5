<?php
declare(strict_types=1);

namespace BlackBox\Server;

use BlackBox\Server\Account\Account;
use BlackBox\Server\Account\AccountMail;
use BlackBox\Server\Account\Users;
use BlackBox\Server\Account\WebAuth;
use BlackBox\Server\Admin\Admin;
use BlackBox\Server\Admin\AdminAudit;
use BlackBox\Server\Admin\AdminSettings;
use BlackBox\Server\Admin\AdminNorms;
use BlackBox\Server\Admin\AdminUsers;
use BlackBox\Server\Admin\RedirectException;
use BlackBox\Server\Api\Api;
use BlackBox\Server\Api\ApiAuth;
use BlackBox\Server\Http\HttpError;
use BlackBox\Server\Http\Request;
use BlackBox\Server\Http\Response;
use BlackBox\Server\Http\Router;
use BlackBox\Server\Http\Session;
use BlackBox\Server\Mail\Mailer;
use BlackBox\Server\Security\Audit;
use BlackBox\Server\Security\Crypto;
use BlackBox\Server\Security\TwoFactor;
use BlackBox\Server\Security\RateLimiter;
use BlackBox\Server\Site\Site;

/** Wires everything together and handles one request. */
final class App
{
    public function __construct(private readonly Config $config, private readonly string $root)
    {
    }

    public function run(): void
    {
        $request = Request::fromGlobals($this->config->basePath(), (bool)$this->config->get('trust_proxy', false));
        $isApi = str_starts_with($request->path, '/api/');
        try {
            $response = $this->handle($request);
        } catch (RedirectException $e) {
            $response = Response::redirect($e->location);
        } catch (HttpError $e) {
            $response = $isApi ? Response::problem($e) : $this->errorPage($e->status, $e->title, $e->detail);
        } catch (\Throwable $e) {
            $this->logError($e);
            $detail = $this->config->debug() ? $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() : '';
            $response = $isApi
                ? Response::problem(new HttpError(500, 'Server error', $detail))
                : $this->errorPage(500, 'Something went wrong', $detail);
        }
        $this->addSecurityHeaders($response, $request, $isApi);
        $response->send();
    }

    private function handle(Request $request): Response
    {
        if ($this->config->get('require_https', true) && !$request->https) {
            if ($request->method === 'GET' && !str_starts_with($request->path, '/api/')) {
                return Response::redirect('https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $request->uri, 301);
            }
            throw new HttpError(403, 'HTTPS required', 'Use https://');
        }

        $db = new Db($this->config->get('db'));
        $limits = new RateLimiter($db);
        $audit = new Audit($db);
        $view = new View($this->root . '/templates', $this->config->basePath());

        $settings = new Settings($db);
        $users = new Users($db);
        $crypto = new Crypto($this->config->secretKey());
        $siteUrl = rtrim($settings->get(Settings::SITE_URL), '/') ?: $this->config->siteUrl();
        $sessionPath = (string)$this->config->get('session_path', $this->root . '/sessions');
        $webAuth = new WebAuth($db, $users, Session::user($this->config->basePath(), $sessionPath), $settings);
        $mail = new AccountMail(new Mailer($settings->mail((array)$this->config->get('mail', []), $crypto)), $view, $siteUrl);
        $userTwoFactor = new TwoFactor($db, $crypto, 'users');
        $admin = new Admin($db, $this->config, $limits, $audit, $view);

        $router = new Router();
        (new Api($db, new ApiAuth($db, $settings), $limits, $audit, $settings, $users, $webAuth, $userTwoFactor, $siteUrl))->routes($router);
        (new AdminUsers($admin, $db, $users, $userTwoFactor, $mail, $audit))->routes($router);
        (new AdminAudit($admin, $db, $audit))->routes($router);
        (new AdminSettings($admin, $db, $this->config, $settings, $audit, $this->root))->routes($router);
        (new AdminNorms($admin, $db, $audit, $this->root . '/sql'))->routes($router); // before Admin: /admin/games/norms is not a code
        $admin->routes($router);
        (new Account($db, $this->config, $settings, $users, $webAuth, $userTwoFactor, $mail, $limits, $audit, $view))->routes($router);
        (new Site($db, $view, $webAuth, $settings, $this->config->basePath()))->routes($router);
        return $router->dispatch($request);
    }

    private function addSecurityHeaders(Response $response, Request $request, bool $isApi): void
    {
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=()',
            'Content-Security-Policy' => $isApi
                ? "default-src 'none'; frame-ancestors 'none'"
                : "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
                  . "form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'",
        ];
        if ($request->https) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000';
        }
        $response->headers += $headers;
    }

    private function errorPage(int $status, string $title, string $detail): Response
    {
        $view = new View($this->root . '/templates', $this->config->basePath());
        return Response::html($view->render('site/error', ['title' => $title, 'detail' => $detail, 'status' => $status], 'site/layout'), $status);
    }

    private function logError(\Throwable $e): void
    {
        $file = (string)$this->config->get('log_file', '');
        $line = '[' . gmdate('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n";
        if ($file !== '' && (is_dir(dirname($file)) || @mkdir(dirname($file), 0700, true))) {
            @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
        } else {
            error_log($line);
        }
    }
}
