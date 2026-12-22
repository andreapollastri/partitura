<?php

declare(strict_types=1);

namespace Partitura\Tests;

use Carbon\Carbon;
use Partitura\Http\Client\Http;
use Partitura\Http\Session as VisitorSession;
use Partitura\Support\App;
use Partitura\Tests\Support\CommandRun;
use Partitura\Tests\Support\FakeHttp;
use Partitura\Tests\Support\Kernel;
use Partitura\Tests\Support\ScratchProject;
use Partitura\Tests\Support\TestResponse;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockFileSessionStorage;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * An application with the bundle in it, and what a test does to it: run a
 * command, open a page as a visitor, change an option, put a double in the
 * place of a service.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    private const SESSION = 'MOCKSESSID';

    protected ?Kernel $kernel = null;

    private string $environment = 'test';

    /** @var array<string, mixed> */
    private array $configuration = [];

    /** @var array<string, array<string, mixed>> */
    private array $application = [];

    /** @var array<string, mixed> */
    private array $options = [];

    /** @var array<class-string, object> */
    private array $doubles = [];

    /** @var array<string, string> */
    private array $cookies = [];

    /** @var array<string, string> */
    private array $headers = [];

    /** @var array<string, string> */
    private array $server = [];

    /** @var array<string, string|null> */
    private array $variables = [];

    /** @var list<string> */
    private array $inherited = [];

    private bool $sendsToken = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inherited = array_keys(getenv());
        ScratchProject::reset();
        $this->option('enabled', true);
        // No test moves the branches of the project unless it asks.
        $this->option('story_branches', false);
        FakeHttp::reset();
        $this->container();
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        Http::use(null);
        Carbon::setTestNow();

        foreach ($this->variables as $name => $value) {
            $this->putVariable($name, $value);
        }

        $this->variables = [];

        // What a command wrote to `.env.local` it also put in this process: the next test starts without it.
        foreach (array_keys(getenv()) as $name) {
            if (str_starts_with($name, 'PARTITURA_') && !in_array($name, $this->inherited, true)) {
                $this->putVariable($name, null);
            }
        }

        // The kernel puts one of its own at every boot.
        while (true) {
            $previous = set_exception_handler(static fn () => null);
            restore_exception_handler();

            if ($previous === null) {
                break;
            }

            restore_exception_handler();
        }

        parent::tearDown();
    }

    public function kernel(): Kernel
    {
        $this->container();
        assert($this->kernel !== null);

        return $this->kernel;
    }

    public function container(): ContainerInterface
    {
        if ($this->kernel === null) {
            $this->kernel = new Kernel($this->environment, $this->configuration, $this->application);
            $this->kernel->boot();
            $container = $this->kernel->getContainer()->get('test.service_container');

            foreach ($this->doubles as $id => $double) {
                $container->set($id, $double);
            }

            foreach ($this->options as $key => $value) {
                App::runtime()->options->set($key, $value);
            }
        }

        return $this->kernel->getContainer()->get('test.service_container');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function app(string $class): object
    {
        $service = $this->container()->get($class);
        assert($service instanceof $class);

        return $service;
    }

    /**
     * A container with nothing built in it yet: what a service kept in
     * memory is gone. What the test set is still there.
     */
    public function refresh(): void
    {
        if ($this->kernel === null) {
            return;
        }

        $this->kernel->shutdown();
        $this->kernel = null;
        $this->container();
    }

    /**
     * A double in the place of a service, for whoever asks for it.
     *
     * @param class-string $class
     */
    public function swap(string $class, ?object $double): void
    {
        if ($double === null) {
            unset($this->doubles[$class]);
        } else {
            $this->doubles[$class] = $double;
        }

        $this->refresh();
    }

    public function option(string $key, mixed $value): void
    {
        $this->options[$key] = $value;

        if ($this->kernel !== null) {
            App::runtime()->options->set($key, $value);
        }
    }

    /**
     * What a project writes in `config/packages/partitura.yaml`.
     *
     * @param array<string, mixed> $configuration
     */
    public function configuration(array $configuration): void
    {
        $this->configuration = $configuration;
        $this->refresh();
    }

    /**
     * What the application configures beside the bundle: the extension —
     * `framework`, `monolog`, `twig`, `debug` — and what it is told. The
     * bundle of one that is named is there too.
     *
     * @param array<string, array<string, mixed>> $extensions
     */
    public function application(array $extensions): void
    {
        $this->application = array_replace_recursive($this->application, $extensions);
        $this->refresh();
    }

    /**
     * The clock stands still until the end of the test.
     */
    public function freezeTime(): void
    {
        Carbon::setTestNow(Carbon::now());
    }

    public function travel(int $seconds): void
    {
        Carbon::setTestNow(Carbon::now()->addSeconds($seconds));
    }

    /**
     * Where the application is served, as `DEFAULT_URI` tells.
     */
    public function address(string $url): void
    {
        $this->variable('DEFAULT_URI', $url);
    }

    public function environment(string $name): void
    {
        $this->environment = $name;
        $this->refresh();
    }

    /**
     * A variable of the environment, until the end of the test.
     */
    public function variable(string $name, ?string $value): void
    {
        $this->variables += [$name => is_string($now = getenv($name)) ? $now : null];
        $this->putVariable($name, $value);
        $this->refresh();
    }

    private function putVariable(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);

            return;
        }

        putenv($name.'='.$value);
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    public function projectPath(string $path = ''): string
    {
        return ScratchProject::path().($path === '' ? '' : '/'.$path);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function console(string $command, array $parameters = []): CommandRun
    {
        $this->container();

        return new CommandRun($command, $parameters);
    }

    /**
     * The session of the visitor, as the pages see it. Changed from here, it
     * is written when the next page is opened.
     */
    public function session(): VisitorSession
    {
        $this->container();
        $id = $this->cookies[self::SESSION] ??= bin2hex(random_bytes(16));
        $storage = new MockFileSessionStorage($this->sessionFolder(), self::SESSION);
        $storage->setId($id);
        $session = new Session($storage);
        $session->start();

        $request = new Request();
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $this->opened = $session;

        return new VisitorSession($stack);
    }

    private ?Session $opened = null;

    /**
     * @param array<string, mixed> $values
     */
    public function withSession(array $values): static
    {
        $session = $this->session();

        foreach ($values as $key => $value) {
            $session->put($key, $value);
        }

        $this->keepSession();

        return $this;
    }

    public function keepSession(): void
    {
        if ($this->opened?->isStarted()) {
            $this->opened->save();
        }

        $this->opened = null;
    }

    public function csrfToken(): string
    {
        $token = $this->session()->token();
        $this->keepSession();

        return $token;
    }

    /**
     * Forms sent from here on come from another page than ours.
     */
    public function withoutCsrfToken(): void
    {
        $this->sendsToken = false;
    }

    /**
     * A visitor with no cookie: another browser.
     */
    public function newVisitor(): void
    {
        $this->cookies = [];
    }

    /**
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): static
    {
        $this->headers = $headers + $this->headers;

        return $this;
    }

    public function withHeader(string $name, string $value): static
    {
        return $this->withHeaders([$name => $value]);
    }

    public function withToken(string $token): static
    {
        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    /**
     * @param array<string, string> $server
     */
    public function withServerVariables(array $server): static
    {
        $this->server = $server;

        return $this;
    }

    public function withCookie(string $name, string $value): static
    {
        $this->cookies[$name] = $value;

        return $this;
    }

    /**
     * The page the visitor comes from.
     */
    public function from(string $address): static
    {
        return $this->withHeader('Referer', str_starts_with($address, 'http') ? $address : 'http://localhost'.$address);
    }

    /**
     * @param array<string, string> $headers
     */
    public function get(string $address, array $headers = []): TestResponse
    {
        return $this->request('GET', $address, [], $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public function getJson(string $address, array $headers = []): TestResponse
    {
        return $this->request('GET', $address, [], $headers + ['Accept' => 'application/json']);
    }

    /**
     * A form sent from a page of the dashboard, with the token it carries.
     *
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function post(string $address, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('POST', $address, $data, $headers);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function postJson(string $address, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('POST', $address, [], $headers + ['Accept' => 'application/json', 'Content-Type' => 'application/json'], (string) json_encode($data));
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public function request(string $method, string $address, array $data = [], array $headers = [], ?string $content = null): TestResponse
    {
        $this->container();
        $this->keepSession();
        [$files, $fields] = self::filesOf($data);
        $request = Request::create($address, $method, $fields, $this->cookies, $files, $this->server, $content);

        foreach ($headers + $this->headers as $name => $value) {
            $request->headers->set($name, $value);
        }

        // A page of the dashboard sends the token of the session with every
        // form. A test about a form without it says so.
        if ($this->sendsToken && !$request->isMethodSafe() && !$request->headers->has('Authorization') && !$request->headers->has('X-CSRF-TOKEN') && !array_key_exists('_token', $data)) {
            $request->headers->set('X-CSRF-TOKEN', $this->csrfToken());
            $request->cookies->add($this->cookies);
        }

        $kernel = $this->kernel;
        assert($kernel !== null);
        $thrown = null;
        $listener = static function (ExceptionEvent $event) use (&$thrown): void {
            $thrown = $event->getThrowable();
        };
        $dispatcher = $this->container()->get('event_dispatcher');
        $dispatcher->addListener(KernelEvents::EXCEPTION, $listener, 1000);
        $response = $kernel->handle($request);
        $dispatcher->removeListener(KernelEvents::EXCEPTION, $listener);
        $kernel->terminate($request, $response);

        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->isCleared()) {
                unset($this->cookies[$cookie->getName()]);
            } else {
                $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return new TestResponse($response, $this, $thrown);
    }

    private function sessionFolder(): string
    {
        return $this->kernel?->getCacheDir().'/sessions';
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array{0: array<array-key, mixed>, 1: array<array-key, mixed>}
     */
    private static function filesOf(array $data): array
    {
        $files = [];
        $fields = [];

        foreach ($data as $key => $value) {
            if ($value instanceof \SplFileInfo) {
                $files[$key] = $value;
            } elseif (is_array($value)) {
                [$inner, $rest] = self::filesOf($value);

                if ($inner !== []) {
                    $files[$key] = $inner;
                }

                if ($rest !== [] || $inner === []) {
                    $fields[$key] = $rest;
                }
            } elseif ($value !== null) {
                $fields[$key] = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) ? (string) $value : $value);
            }
        }

        return [$files, $fields];
    }
}
