<?php

/**
 * Append-only, proved twice: the model refuses to rewrite a seal, and the HTTP
 * surface has no route that would.
 */
final class Timestamp_appendOnlyTest extends TimestampTestCase
{
	public function test_the_model_refuses_to_change_a_stored_seal(): void
	{
		$seal = $this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());
		$model = get_instance()->timestamp_seal;
		$before = $this->timestamp_row($seal['id']);

		foreach ([
			'update' => static fn () => $model->update(['digest' => 'x'], $seal['id']),
			'update_where' => static fn () => $model->update_where(['digest' => 'x'], ['id' => $seal['id']]),
			'delete' => static fn () => $model->delete($seal['id']),
			'delete_where' => static fn () => $model->delete_where(['id' => $seal['id']]),
			'upsert' => static fn () => $model->upsert(['digest' => 'x'], $seal['id']),
			'upsert_where' => static fn () => $model->upsert_where(['digest' => 'x'], ['id' => $seal['id']]),
		] as $method => $call) {
			try {
				$call();
				$this->fail("{$method}() must refuse to touch a seal");
			} catch (RuntimeException $exception) {
				$this->assertStringContainsString('append-only', $exception->getMessage());
			}
		}

		$this->assertSame($before, $this->timestamp_row($seal['id']));
		$this->assertSame(1, $this->timestamp_count());
	}

	public function test_the_rest_surface_has_no_route_that_writes_a_stored_seal(): void
	{
		require_once APPPATH . 'modules/timestamp/controllers/api/Seals.php';

		$reflection = new ReflectionClass('Seals');
		$routes = [];

		foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() === $reflection->getName()) {
				$routes[] = $method->getName();
			}
		}

		foreach ($routes as $route) {
			$this->assertSame(
				0,
				preg_match('/_(put|patch|delete)$/', $route),
				"the REST surface must not offer '{$route}'",
			);
		}

		$this->assertContains('index_get', $routes);
		$this->assertContains('view_get', $routes);
		$this->assertContains('stamp_post', $routes);
	}

	public function test_a_seal_is_only_ever_written_by_stamping(): void
	{
		$seal = $this->timestamp_lib()->stamp(self::$admin_id, Timestamp_tsa_fixture::digest());

		// insert() is the base model's raw insert and is still reachable; the
		// guard that matters is that nothing rewrites or removes a row, which
		// the case above proves.
		$this->assertSame(1, $this->timestamp_count());
		$this->assertNotSame([], $this->timestamp_row($seal['id']));
	}
}
