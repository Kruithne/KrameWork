<?php
	use KrameWork\Database\ConnectionString;
	use KrameWork\Database\Database;
	use KrameWork\Database\Schema\SQLiteMetaTable;
	use KrameWork\HTTP\Router;
	use KrameWork\HTTP\RouteRequest;
	use KrameWork\HTTP\RouteResponse;
	use KrameWork\HTTP\Webhook;
	use KrameWork\Runtime\ErrorHandler;
	use KrameWork\Security\Password;
	use KrameWork\Users\IUserMailer;
	use KrameWork\Users\Schema\DatabaseType;
	use KrameWork\Users\Schema\UserAccountsTable;
	use KrameWork\Users\Schema\UserPermissionsTable;
	use KrameWork\Users\Schema\UserSessionsTable;
	use KrameWork\Users\Schema\UserVerificationCodesTable;
	use KrameWork\Users\UserManager;
	use KrameWork\Users\UserSession;
	use KrameWork\Users\UserSessionManager;

	require_once(__DIR__ . '/../src/HTTP/Router.php');
	require_once(__DIR__ . '/../src/HTTP/Webhook.php');
	require_once(__DIR__ . '/../src/Runtime/ErrorHandler.php');
	require_once(__DIR__ . '/../src/Database/Database.php');
	require_once(__DIR__ . '/../src/Database/Schema/SQLiteMetaTable.php');
	require_once(__DIR__ . '/../src/Users/UserManager.php');
	require_once(__DIR__ . '/../src/Users/UserSessionManager.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserAccountsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserPermissionsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserSessionsTable.php');
	require_once(__DIR__ . '/../src/Users/Schema/UserVerificationCodesTable.php');

	class RouterTest extends PHPUnit\Framework\TestCase
	{
		const PERMISSION_ADMIN = 1;

		/**
		 * Test that a route parameter is given to the handler.
		 */
		public function testRouteParameterIsGivenToHandler() {
			$router = new Router();
			$router->get('/news/:slug', fn(RouteRequest $req) => 'news ' . $req->param('slug'));

			$this->assertSame('news hello', $router->handle('GET', '/news/hello?page=2')->body);
		}

		/**
		 * Test that a trailing wildcard does not keep '..' segments, so a handler cannot get a path outside its directory.
		 */
		public function testWildcardRemovesParentSegments() {
			$router = new Router();
			$router->get('/files/*', fn(RouteRequest $req) => (string) $req->param('*'));

			$this->assertSame('a/b', $router->handle('GET', '/files/a/%2E%2E/b')->body);
		}

		/**
		 * Test that a path with no route returns 404.
		 */
		public function testUnknownPathReturns404() {
			$router = new Router();
			$router->get('/', fn() => 'home');

			$this->assertSame(404, $router->handle('GET', '/missing')->status);
		}

		/**
		 * Test that a known path with the wrong method returns 405 and lists the accepted methods.
		 */
		public function testWrongMethodReturns405() {
			$router = new Router();
			$router->post('/form', fn() => 'ok');

			$response = $router->handle('GET', '/form');
			$this->assertSame(405, $response->status);
			$this->assertSame('POST', $response->getHeader('Allow'));
		}

		/**
		 * Test that a GET route answers a HEAD request without a body.
		 */
		public function testHeadRequestHasNoBody() {
			$router = new Router();
			$router->get('/', fn() => 'home');

			$response = $router->handle('HEAD', '/');
			$this->assertSame(200, $response->status);
			$this->assertSame('', $response->body);
		}

		/**
		 * Test that an array from a handler is sent as JSON.
		 */
		public function testArrayResultIsSentAsJSON() {
			$router = new Router();
			$router->get('/status', fn() => ['ok' => true]);

			$response = $router->handle('GET', '/status');
			$this->assertSame('{"ok":true}', $response->body);
			$this->assertSame(RouteResponse::CONTENT_TYPE_JSON, $response->getHeader('Content-Type'));
		}

		/**
		 * Test that output from echo is the body when the handler returns nothing.
		 */
		public function testEchoOutputIsBody() {
			$router = new Router();
			$router->get('/', function () {
				echo 'echoed';
			});

			$this->assertSame('echoed', $router->handle('GET', '/')->body);
		}

		/**
		 * Test that a status code from a handler shows the error document for that code.
		 */
		public function testStatusCodeResultShowsErrorDocument() {
			$router = new Router();
			$router->error(403, fn(RouteRequest $req, int $status) => 'denied');
			$router->get('/secret', fn() => 403);

			$response = $router->handle('GET', '/secret');
			$this->assertSame(403, $response->status);
			$this->assertSame('denied', $response->body);
		}

		/**
		 * Test that an error template gets the status code and its text.
		 */
		public function testErrorTemplateGetsCodeAndText() {
			$router = new Router();
			$router->errorTemplate(__DIR__ . '/resources/RouterTest/error.php');

			$this->assertSame('404 Not Found', $router->handle('GET', '/missing')->body);
		}

		/**
		 * Test that an unknown path inside a group prefix uses the error document of the group.
		 */
		public function testUnknownPathInGroupUsesGroupErrorDocument() {
			$router = new Router();
			$router->defaultError(fn() => 'html error');
			$router->group('/api')->jsonErrors();

			$this->assertSame('{"status":404,"error":"Not Found"}', $router->handle('GET', '/api/missing')->body);
			$this->assertSame('html error', $router->handle('GET', '/apix')->body);
		}

		/**
		 * Test that a 401 error document can redirect a request without a session to a login page.
		 */
		public function testLoginErrorCanRedirect() {
			$router = new Router($this->createSessions());
			$router->error(401, fn() => RouteResponse::redirect('/login'));
			$router->get('/account', fn() => 'account')->requireLogin();

			$response = $router->handle('GET', '/account');
			$this->assertSame(302, $response->status);
			$this->assertSame('/login', $response->getHeader('Location'));
		}

		/**
		 * Test that a feature of a group applies to the routes in the group.
		 */
		public function testGroupFeatureAppliesToRoutes() {
			$router = new Router();
			$router->group('/admin')->noRobots()->get('/', fn() => 'admin');

			$this->assertSame('noindex, nofollow', $router->handle('GET', '/admin')->getHeader('X-Robots-Tag'));
		}

		/**
		 * Test that a permission route returns 403 for a user without the permission.
		 */
		public function testPermissionRouteRejectsUserWithoutPermission() {
			$router = new Router($this->createSessions(), $this->users);
			$router->get('/admin', fn() => 'admin')->requirePermission(self::PERMISSION_ADMIN);
			$this->login();

			$this->assertSame(403, $router->handle('GET', '/admin')->status);
		}

		/**
		 * Test that a permission route runs the handler for a user with the permission.
		 */
		public function testPermissionRouteAcceptsUserWithPermission() {
			$router = new Router($this->createSessions(), $this->users);
			$router->get('/admin', fn() => 'admin')->requirePermission(self::PERMISSION_ADMIN);
			$this->login();
			$this->users->setPermission($this->userID, self::PERMISSION_ADMIN, true);

			$this->assertSame('admin', $router->handle('GET', '/admin')->body);
		}

		/**
		 * Test that a CSRF route returns 403 if the token of the session is not sent.
		 */
		public function testCSRFRouteRejectsMissingToken() {
			$router = new Router($this->createSessions());
			$router->post('/save', fn() => 'saved')->requireCSRF();
			$this->login();

			$this->assertSame(403, $router->handle('POST', '/save')->status);
		}

		/**
		 * Test that a CSRF route accepts the token of the session in a form field.
		 */
		public function testCSRFRouteAcceptsFormToken() {
			$router = new Router($this->createSessions());
			$router->post('/save', fn() => 'saved')->requireCSRF();
			$session = $this->login();

			$response = $router->handle('POST', '/save', 'csrf_token=' . $session->getCSRFToken(), ['Content-Type' => 'application/x-www-form-urlencoded']);
			$this->assertSame('saved', $response->body);
		}

		/**
		 * Test that a JSON route gives the decoded body to the handler.
		 */
		public function testJSONRouteGivesBodyToHandler() {
			$router = new Router();
			$router->json('/api/echo', fn(RouteRequest $req) => ['name' => $req->getJSON()->name ?? null]);

			$response = $router->handle('POST', '/api/echo', '{"name":"foo"}', ['Content-Type' => 'application/json; charset=utf-8']);
			$this->assertSame('{"name":"foo"}', $response->body);
		}

		/**
		 * Test that a JSON route returns 415 for a body that is not declared as JSON.
		 */
		public function testJSONRouteRejectsOtherContentType() {
			$router = new Router();
			$router->json('/api/echo', fn() => []);

			$this->assertSame(415, $router->handle('POST', '/api/echo', '{}', ['Content-Type' => 'text/plain'])->status);
		}

		/**
		 * Test that a JSON route returns 400 for a body that is not a JSON object.
		 */
		public function testJSONRouteRejectsInvalidBody() {
			$router = new Router();
			$router->json('/api/echo', fn() => []);

			$this->assertSame(400, $router->handle('POST', '/api/echo', '[1, 2', ['Content-Type' => 'application/json'])->status);
		}

		/**
		 * Test that a webhook route returns 401 for a delivery with a signature that is not valid.
		 */
		public function testWebhookRouteRejectsBadSignature() {
			$router = new Router();
			$router->webhook('/hook', new Webhook('secret', 'X-Signature'), fn() => 'ok');

			$response = $router->handle('POST', '/hook', '{"a":1}', ['Content-Type' => 'application/json', 'X-Signature' => 'bad']);
			$this->assertSame(401, $response->status);
		}

		/**
		 * Test that a webhook route gives the decoded payload to the handler.
		 */
		public function testWebhookRouteGivesPayloadToHandler() {
			$router = new Router();
			$router->webhook('/hook', new Webhook('secret', 'X-Signature'), fn(RouteRequest $req, object $payload) => ['a' => $payload->a ?? null]);

			$response = $router->handle('POST', '/hook', '{"a":1}', ['Content-Type' => 'application/json', 'X-Signature' => hash_hmac('sha256', '{"a":1}', 'secret')]);
			$this->assertSame('{"a":1}', $response->body);
		}

		/**
		 * Test that an exception from a handler shows the 500 error document when the router has an error handler.
		 */
		public function testExceptionShows500ErrorDocument() {
			$errorHandler = new ErrorHandler();
			try {
				$router = new Router(null, null, $errorHandler);
				$router->error(500, fn() => 'broken');
				$router->get('/', fn() => throw new RuntimeException('fail'));

				$response = $router->handle('GET', '/');
				$this->assertSame(500, $response->status);
				$this->assertSame('broken', $response->body);
			} finally {
				$errorHandler->deactivate();
			}
		}

		/**
		 * Test that an exception from a handler is thrown when the router has no error handler, so it is not hidden.
		 */
		public function testExceptionIsThrownWithoutErrorHandler() {
			$router = new Router();
			$router->get('/', fn() => throw new RuntimeException('fail'));

			$this->expectException(RuntimeException::class);
			$router->handle('GET', '/');
		}

		/**
		 * Test that a response with the ETag that the client sends in If-None-Match becomes 304 with no body.
		 */
		public function testMatchingETagReturns304() {
			$router = new Router();
			$router->get('/', fn() => new RouteResponse(200, 'home', ['ETag' => '"v1"']));

			$response = $router->handle('GET', '/', '', ['If-None-Match' => 'W/"v0", W/"v1"']);
			$this->assertSame(304, $response->status);
			$this->assertSame('', $response->body);
			$this->assertSame('"v1"', $response->getHeader('ETag'));
		}

		/**
		 * Test that a response is sent in full if the client sends a different ETag.
		 */
		public function testDifferentETagReturnsBody() {
			$router = new Router();
			$router->get('/', fn() => new RouteResponse(200, 'home', ['ETag' => '"v2"']));

			$response = $router->handle('GET', '/', '', ['If-None-Match' => '"v1"']);
			$this->assertSame(200, $response->status);
			$this->assertSame('home', $response->body);
		}

		/**
		 * Test that the etag feature lets a client use the ETag of a response to get 304 on the next request.
		 */
		public function testETagFeatureAllowsRevalidation() {
			$router = new Router();
			$router->get('/', fn() => 'home')->etag();

			$etag = $router->handle('GET', '/')->getHeader('ETag');
			$this->assertNotNull($etag);
			$this->assertSame(304, $router->handle('GET', '/', '', ['If-None-Match' => $etag])->status);
		}

		protected function tearDown(): void {
			$_COOKIE = [];
		}

		private function createSessions(): UserSessionManager {
			$db = new Database(new ConnectionString('sqlite::memory:'), Database::DB_DRIVER_PDO);
			$meta = new SQLiteMetaTable($db);
			(new UserAccountsTable($db, $meta, DatabaseType::SQLITE))->create();
			(new UserVerificationCodesTable($db, $meta))->create();
			(new UserSessionsTable($db, $meta))->create();
			(new UserPermissionsTable($db, $meta))->create();

			$mailer = new class implements IUserMailer {
				public function sendVerificationCode(int $userID, string $email, string $token, string $code): void {}
				public function sendPasswordReset(int $userID, string $email, string $token): void {}
				public function sendPasswordChanged(int $userID, string $email): void {}
			};

			$this->users = new UserManager($db, $mailer);
			$this->userID = $this->users->register('foo@bar.net', new Password('hunter22'), '')->userID;
			$this->sessions = new UserSessionManager($db);
			return $this->sessions;
		}

		private function login(): UserSession {
			$session = $this->sessions->create($this->userID);
			$_COOKIE[UserSessionManager::DEFAULT_COOKIE_NAME] = $session->sessionID;
			return $session;
		}

		private int $userID;
		private UserManager $users;
		private UserSessionManager $sessions;
	}
