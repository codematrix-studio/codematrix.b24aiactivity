<?php

namespace Synapsea\BpAgent;

use Synapsea\BpAgent\Controller\RunController;
use Synapsea\BpAgent\Controller\TemplateController;
use Synapsea\BpAgent\Model\AuditTable;

/**
 * Разбор пути и раздача вызовов.
 *
 * Базовый путь берётся из PATH_INFO. Если веб-сервер его не отдаёт,
 * работает запасной вариант через параметр ?route= — на коробочных
 * порталах конфигурация nginx бывает любой, и упираться в это нельзя.
 */
class Router
{
	public function handle(): void
	{
		$method = $this->resolveMethod();
		$path = $this->resolvePath();

		$auth = Auth::fromHeaders(Http::headers());
		if (!$auth)
		{
			$this->audit(null, $method, $path, 401);
			Http::error('UNAUTHORIZED', 'нужен заголовок Authorization: Bearer <ключ>');

			return;
		}

		try
		{
			$status = $this->route($auth, $method, $path);
		}
		catch (\Throwable $e)
		{
			// Наружу отдаём код и класс, но не трассу: она содержит пути
			// файловой системы портала.
			$this->audit($auth->id, $method, $path, 500, ['exception' => get_class($e), 'message' => $e->getMessage()]);
			Http::error('INTERNAL', 'внутренняя ошибка шлюза', ['exception' => get_class($e)]);

			return;
		}

		$this->audit($auth->id, $method, $path, $status);
	}

	private function route(Auth $auth, string $method, string $path): int
	{
		$controller = new TemplateController($auth);
		$segments = array_values(array_filter(explode('/', trim($path, '/')), static fn($s) => $s !== ''));

		// /ping
		if ($segments === ['ping'])
		{
			return $method === 'GET'
				? $controller->ping()
				: $this->methodNotAllowed();
		}

		// /users
		if ($segments === ['users'])
		{
			return $method === 'GET'
				? $controller->users($_GET)
				: $this->methodNotAllowed();
		}

		// /runs и /runs/{id}
		if (($segments[0] ?? '') === 'runs')
		{
			$runs = new RunController($auth);

			if (count($segments) === 1)
			{
				return $method === 'POST'
					? $runs->start(Http::body())
					: $this->methodNotAllowed();
			}

			if (count($segments) === 2 && $method === 'GET')
			{
				return $runs->show($segments[1]);
			}

			return $this->methodNotAllowed();
		}

		if (($segments[0] ?? '') !== 'templates')
		{
			Http::error('NOT_FOUND', "неизвестный путь {$path}");

			return 404;
		}

		// /templates
		if (count($segments) === 1)
		{
			if ($method === 'GET')
			{
				return $controller->index($_GET);
			}
			if ($method === 'POST')
			{
				return $controller->create(Http::body());
			}

			return $this->methodNotAllowed();
		}

		$id = (int)($segments[1] ?? 0);
		if ($id <= 0)
		{
			Http::error('BAD_REQUEST', 'идентификатор шаблона должен быть положительным числом');

			return 400;
		}

		$action = $segments[2] ?? '';

		if ($action === '' && $method === 'GET')
		{
			return $controller->show($id, $_GET);
		}
		if ($action === '' && $method === 'PUT')
		{
			return $controller->update($id, Http::body());
		}
		if ($action === 'subtree' && $method === 'GET')
		{
			return $controller->subtree($id, (string)($_GET['path'] ?? ''));
		}
		if ($action === 'find' && $method === 'GET')
		{
			return $controller->find($id, $_GET);
		}
		if ($action === 'validate' && $method === 'GET')
		{
			return $controller->validate($id);
		}
		if ($action === 'versions' && $method === 'GET')
		{
			return $controller->versions($id);
		}
		if ($action === 'restore' && $method === 'POST')
		{
			return $controller->restore($id, Http::body());
		}

		Http::error('NOT_FOUND', "неизвестное действие {$action}");

		return 404;
	}

	private function methodNotAllowed(): int
	{
		Http::error('METHOD_NOT_ALLOWED', 'метод не поддержан для этого пути');

		return 405;
	}

	/**
	 * Метод запроса с учётом подмены.
	 *
	 * На коробочных порталах PUT нередко не доходит до PHP: его режет либо
	 * конфигурация nginx, либо проактивная защита Битрикса, причём молча —
	 * приходит 401 с пустым телом, и выглядит это как отказ авторизации,
	 * хотя ключ ни при чём.
	 *
	 * Поэтому POST с заголовком X-HTTP-Method-Override: PUT равнозначен PUT.
	 * Подменять можно только на PUT и DELETE: разрешать превращение GET в
	 * запись значило бы дать возможность править шаблоны обычной ссылкой.
	 */
	private function resolveMethod(): string
	{
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		if ($method !== 'POST')
		{
			return $method;
		}

		$override = strtoupper(trim(
			(string)(Http::header('X-HTTP-Method-Override') ?? ($_GET['_method'] ?? ''))
		));

		return in_array($override, ['PUT', 'DELETE'], true) ? $override : $method;
	}

	private function resolvePath(): string
	{
		$path = (string)($_SERVER['PATH_INFO'] ?? '');
		if ($path === '' && isset($_GET['route']))
		{
			$path = '/' . ltrim((string)$_GET['route'], '/');
		}

		return $path === '' ? '/ping' : $path;
	}

	private function audit(?int $tokenId, string $method, string $path, int $status, array $details = []): void
	{
		try
		{
			AuditTable::write([
				'token_id' => $tokenId,
				'method' => $method,
				'path' => $path,
				'status' => $status,
				'details' => $details ?: null,
			]);
		}
		catch (\Throwable $e)
		{
			// Журнал не должен ронять ответ.
		}
	}
}
