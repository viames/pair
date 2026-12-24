<?php

declare(strict_types=1);

use Pair\Core\AdapterKeys;
use Pair\Core\AdapterRegistry;
use Pair\Data\ArraySerializableData;
use Pair\Data\MapsFromRecord;
use Pair\Data\ReadModel;
use Pair\Http\Input;
use Pair\Http\JsonResponse;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Collection;
use Pair\Orm\Query;
use Pair\Web\PageResponse;

if ('cli' !== PHP_SAPI or !isset($argv)) {
	throw new RuntimeException('Run the Pair benchmarks from the CLI with argument processing enabled.');
}

// Support a framework checkout and an installed Composer package with any vendor directory.
$autoload = dirname(__DIR__) . '/vendor/autoload.php';
require is_file($autoload) ? $autoload : dirname(__DIR__, 3) . '/autoload.php';
require __DIR__ . '/BenchmarkRunner.php';

/**
 * Minimal ActiveRecord double used for v3/v4 benchmark comparisons.
 */
final class BenchmarkRecord extends ActiveRecord {

	/**
	 * Synthetic primary key definition.
	 */
	public const TABLE_KEY = 'id';

	/**
	 * Synthetic table name.
	 */
	public const TABLE_NAME = 'benchmark_records';

	/**
	 * Synthetic identifier.
	 */
	public mixed $id = null;

	/**
	 * Synthetic name.
	 */
	public mixed $name = null;

	/**
	 * Synthetic email.
	 */
	public mixed $email = null;

	/**
	 * Return a stable bind map for the benchmark double.
	 *
	 * @return	array<string, string>
	 */
	public static function getBinds(): array {

		return [
			'id' => 'id',
			'name' => 'name',
			'email' => 'email',
		];

	}

	/**
	 * Export the benchmark record as a plain array.
	 *
	 * @return	array<string, mixed>
	 */
	public function toArray(): array {

		return [
			'id' => $this->id,
			'name' => $this->name,
			'email' => $this->email,
		];

	}

}

/**
 * Small explicit read model used in benchmark comparisons.
 */
final readonly class BenchmarkReadModel implements ReadModel, MapsFromRecord {

	use ArraySerializableData;

	/**
	 * Build the benchmark read model.
	 */
	public function __construct(
		public int $id,
		public string $name,
		public string $email
	) {}

	/**
	 * Map the benchmark record into the explicit read model.
	 */
	public static function fromRecord(ActiveRecord $record): static {

		if (!$record instanceof BenchmarkRecord) {
			throw new InvalidArgumentException('Expected the benchmark fixture.');
		}

		return new self(
			(int)$record->id,
			(string)$record->name,
			(string)$record->email
		);

	}

	/**
	 * Export the read model as an array.
	 *
	 * @return	array<string, mixed>
	 */
	public function toArray(): array {

		return [
			'id' => $this->id,
			'name' => $this->name,
			'email' => $this->email,
		];

	}

}

/**
 * Simple typed page state used for layout benchmarks.
 */
final readonly class BenchmarkPageState {

	/**
	 * Build the page state.
	 */
	public function __construct(public string $message) {}

}

/**
 * Use fixed local inputs. Neither row hydration nor query compilation executes SQL.
 *
 * @return array<string, array{iterations: int, run: Closure}>
 */
function benchmarkScenarios(string $templateFile, bool $extended): array {

	$row = (object)['id' => 7, 'name' => 'Alice', 'email' => 'alice@example.test'];
	$record = BenchmarkRecord::hydrateFromRow($row);
	$scenarios = [
		'bootstrap_minimal_v4_input' => [
			'iterations' => 100000,
			'run' => static fn() => new Input('POST', ['page' => '1'], ['name' => 'Alice'], ['content-type' => 'application/json'])
		],
		'record_payload_v3_to_array' => [
			'iterations' => 200000,
			'run' => static fn() => $record->toArray()
		],
		'record_payload_v4_read_model' => [
			'iterations' => 200000,
			'run' => static fn() => BenchmarkReadModel::fromRecord($record)->toArray()
		],
		'json_endpoint_v4_prepare' => [
			'iterations' => 200000,
			'run' => static function () use ($record): JsonResponse {
				$payload = BenchmarkReadModel::fromRecord($record);
				json_encode($payload->toArray(), JSON_THROW_ON_ERROR);
				return new JsonResponse($payload, 200);
			}
		],
		'server_rendered_v4_page' => [
			'iterations' => 20000,
			'run' => static function () use ($templateFile): void {
				$response = new PageResponse($templateFile, new BenchmarkPageState('Hello Pair v4'));
				ob_start();
				try {
					$response->send();
				} finally {
					ob_end_clean();
				}
			}
		]
	];

	if (!$extended) {
		return $scenarios;
	}

	$orders = new Collection(array_map(static fn(int $id) => ['id' => $id, 'total' => $id * 2], range(1, 100)));
	$registry = new AdapterRegistry();
	$registry->setFactory(AdapterKeys::STORAGE, static fn() => new ArrayObject());
	$storage = $registry->require(AdapterKeys::STORAGE);

	$scenarios['orm_hydrate_row'] = [
		'iterations' => 100000,
		'run' => static fn() => BenchmarkRecord::hydrateFromRow($row)
	];
	$scenarios['orm_compile_select'] = [
		'iterations' => 20000,
		'run' => static function (): array {
			$query = Query::table('orders')->select('id', 'total')->where('client_id', 7)
				->whereIn('state', ['paid', 'open'])->orderBy('id', 'desc')->limit(20);
			return [$query->toSql(), $query->getBindings()];
		}
	];
	$scenarios['collection_filter_100'] = [
		'iterations' => 20000,
		'run' => static fn() => $orders->filter(static fn(array $order) => $order['total'] > 100)->pluck('id')->all()
	];
	$scenarios['adapter_lookup'] = [
		'iterations' => 200000,
		'run' => static fn() => $registry->require(AdapterKeys::STORAGE, ArrayObject::class)
	];

	// Check the workloads outside the timed loops. Returning less data must not look faster.
	$hydrated = $scenarios['orm_hydrate_row']['run']();
	[$sql, $bindings] = $scenarios['orm_compile_select']['run']();
	if (!$hydrated->isLoaded() or $hydrated->toArray() !== (array)$row
		or $sql !== 'SELECT `id`, `total` FROM `orders` WHERE `client_id` = ? AND `state` IN (?, ?) ORDER BY `id` DESC LIMIT 20'
		or [7, 'paid', 'open'] !== $bindings
		or range(51, 100) !== $scenarios['collection_filter_100']['run']()
		or $storage !== $scenarios['adapter_lookup']['run']()) {
		throw new RuntimeException('Unexpected benchmark fixture result.');
	}

	return $scenarios;

}

try {
	$arguments = array_slice($argv, 1);
	$templateFile = tempnam(sys_get_temp_dir(), 'pair-benchmark-layout-');
	if (false === $templateFile) {
		throw new RuntimeException('Unable to allocate a temporary layout.');
	}

	try {
		$layout = '<?php print htmlspecialchars($state->message, ENT_QUOTES, "UTF-8");';
		if (strlen($layout) !== file_put_contents($templateFile, $layout)) {
			throw new RuntimeException('Unable to write the benchmark layout.');
		}
		$scenarios = benchmarkScenarios($templateFile, [] !== $arguments);
		$status = BenchmarkRunner::run($scenarios, $arguments);
	} finally {
		unlink($templateFile);
	}
} catch (Throwable $error) {
	fwrite(STDERR, $error->getMessage() . PHP_EOL);
	exit(1);
}

if (0 !== $status) {
	exit($status);
}
