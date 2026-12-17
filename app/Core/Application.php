<?php

declare(strict_types=1);

namespace App\Core;

use App\Repositories\UserRepository;
use Throwable;

final class Application
{
    private static ?self $instance = null;
    private Router $router;
    private Request $request;
    private Database $database;
    private ?Database $careerDatabase = null;
    private ?Database $socialDatabase = null;
    private ?Database $tournamentsDatabase = null;
    private ?Database $fantasyDatabase = null;
    private Auth $auth;

    /** @var array<string, mixed> */
    private array $config = [];

    public static function create(): self
    {
        $app = new self();
        self::$instance = $app;
        $app->boot();

        return $app;
    }

    public static function getInstance(): self
    {
        if (!self::$instance) {
            throw new \RuntimeException('Aplikace není inicializována.');
        }

        return self::$instance;
    }

    private function boot(): void
    {
        $root = dirname(__DIR__, 2);
        $this->config = [
            'app' => require $root . '/config/app.php',
            'database' => require $root . '/config/database.php',
            'career' => require $root . '/config/career.php',
            'social' => require $root . '/config/social.php',
            'tournaments' => require $root . '/config/tournaments.php',
            'fantasy' => require $root . '/config/fantasy.php',
        ];
        $this->router = new Router();
        $this->request = new Request();
        $this->database = new Database($this->config['database']);
        $this->auth = new Auth(new UserRepository($this->database));
    }

    public function run(): void
    {
        try {
            require dirname(__DIR__, 2) . '/routes/web.php';
            $match = $this->router->dispatch($this->request);
            if ($match === null) {
                $this->abort(404);
            }
            $handler = $match['handler'];
            if (is_array($handler)) {
                [$class, $method] = $handler;
                $controller = new $class();
                $controller->{$method}($this->request, $match['params']);
                return;
            }
            $handler($this->request, $match['params']);
        } catch (Throwable $e) {
            $debug = (bool) ($this->config['app']['debug'] ?? false);
            $this->abort(500, $debug ? $e->getMessage() : 'Došlo k neočekávané chybě.');
        }
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function request(): Request
    {
        return $this->request;
    }

    public function db(): Database
    {
        return $this->database;
    }

    /** Samostatné připojení ke kariérní DB. Vzniká až při prvním použití. */
    public function careerDb(): Database
    {
        return $this->careerDatabase ??= new Database($this->config['career']);
    }

    /** Samostatné připojení k DB Dartiqo Social. Vzniká až při prvním použití. */
    public function socialDb(): Database
    {
        return $this->socialDatabase ??= new Database($this->config['social']);
    }

    /** Samostatné připojení k DB Tournament Hub (dartiqo_tournaments). Vzniká až při prvním použití. */
    public function tournamentsDb(): Database
    {
        return $this->tournamentsDatabase ??= new Database($this->config['tournaments']);
    }

    /** Jen pro testy: podstrčí připojení k testovací DB turnajů. */
    public function useTournamentsDb(Database $db): void
    {
        $this->tournamentsDatabase = $db;
    }

    /** Samostatné připojení k DB DARTIQO FANTASY (dartiqo_fantasy). Vzniká až při prvním použití. */
    public function fantasyDb(): Database
    {
        return $this->fantasyDatabase ??= new Database($this->config['fantasy']);
    }

    /** Jen pro testy: podstrčí připojení k testovací DB fantasy. */
    public function useFantasyDb(Database $db): void
    {
        $this->fantasyDatabase = $db;
    }

    /** @return array<string, mixed> */
    public function config(string $key): array
    {
        return $this->config[$key] ?? [];
    }

    public function auth(): Auth
    {
        return $this->auth;
    }

    public function redirect(string $path): never
    {
        header('Location: ' . $this->url($path), true, 302);
        exit;
    }

    public function url(string $path = '/'): string
    {
        $base = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
        $base = rtrim($base, '/');
        if ($base === '/') {
            $base = '';
        }
        $hash = '';
        $hashPos = strpos($path, '#');
        if ($hashPos !== false) {
            $hash = substr($path, $hashPos);
            $path = substr($path, 0, $hashPos);
        }
        if ($path === '' || $path === '/') {
            return $base . '/' . $hash;
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        return $base . $path . $hash;
    }

    public function abort(int $status, string $message = ''): never
    {
        http_response_code($status);
        if ($status === 404 && !headers_sent()) {
            View::render('errors.404', [
                'title' => 'Nenalezeno | Dartiqo',
                'bodyClass' => '',
            ]);
            exit;
        }
        echo $message !== '' ? e($message) : 'Chyba';
        exit;
    }
}
