<?php

namespace Pair\Core;

use Pair\Core\Logger;
use Pair\Exceptions\AppException;
use Pair\Exceptions\CriticalException;
use Pair\Exceptions\ErrorCodes;
use Pair\Helpers\Options;
use Pair\Helpers\Translator;
use Pair\Helpers\Utilities;
use Pair\Html\Pagination;
use Pair\Orm\ActiveRecord;

/**
 * Legacy MVC view kept only as a Pair v4 migration bridge.
 *
 * @deprecated Pair v4 prefers typed page state rendered from Pair\Web\Controller.
 *
 * @property Application $app
 * @property Pagination $pagination
 * @property string $name
 * @property string $layout
 * @property string $modulePath
 * @property Translator $translator
 * @property string $moduleUrl
 * @property Model $model
 */
abstract class View {

	use \Pair\Traits\AppTrait;
	use \Pair\Traits\LogTrait;

	/**
	 * Application object.
	 */
	protected Application $app;

	/**
	 * Path to the file, with trailing slash.
	 */
	private string $scriptPath = 'layouts/';

	/**
	 * Content variables for layout.
	 */
	private array $vars = [];

	/**
	 * Typed state object exposed to the layout.
	 */
	protected ?object $state = null;

	/**
	 * Pagination variable.
	 */
	private Pagination $pagination;

	/**
	 * View name, without “View” suffix.
	 */
	private string $name;

	/**
	 * Layout file name, default as view name set by __construct().
	 */
	protected string $layout;

	/**
	 * Path to this module view with no trailing slash.
	 */
	private string $modulePath;

	/**
	 * Translator object.
	 */
	protected Translator $translator;

	/**
	 * Public URL for this module with no trailing slash.
	 */
	private string $moduleUrl;

	/**
	 * Model class object.
	 */
	protected Model $model;

	/**
	 * Constructor.
	 */
	final public function __construct(Model $model) {

		// singleton objects
		$this->app = Application::getInstance();
		$router	= Router::getInstance();
		$this->translator = Translator::getInstance();
		LegacyMvc::emitViewDeprecation(static::class);

		// sets view name and default layout
		$class = get_called_class();
		$moduleName = strtolower(substr($class, 0, strpos($class, 'View')));
		$this->layout = strtolower(substr($class, strpos($class, 'View') + 4, 1)) . substr($class, strpos($class, 'View') + 5);

		// url to the module
		$this->moduleUrl = 'modules/' . $moduleName;

		// path to module folder
		$ref = new \ReflectionClass($this);
		$this->modulePath = dirname($ref->getFileName());

		// pagination
		$this->pagination			= new Pagination();
		$this->pagination->perPage	= Options::get('pagination_pages');
		$this->pagination->page		= $router->getPage();

		// copy the model object
		$this->model = $model;
		$this->model->pagination = $this->pagination;

		try {
			$this->_init();
		} catch (\Exception $e) {

		}

	}



	/**
	 * Management of unknown view’s function.
	 *
	 * @param	string	$name
	 * @param	array	$arguments
	 */
	public function __call($name, $arguments): void {

		throw new AppException('Method '. get_called_class() . '->' . $name .'(), which doesn’t exist, has been called', ErrorCodes::METHOD_NOT_FOUND);

	}

	/**
	 * Returns, if it exists, the variable assigned to the layout,
	 * otherwise the property of the method, otherwise null.
	 *
	 * @param	string	$name	Name of the variable.
	 * @throws	AppException	If the property doesn’t exist.
	 */
	public function __get(string $name): mixed {

		if (array_key_exists($name, $this->vars)) {
			return $this->vars[$name];
		} else if (property_exists($this, $name)) {
			return $this->$name;
		} else {
			throw new AppException('The ' . get_called_class() . '->' . $name. ' property doesn’t exist', ErrorCodes::PROPERTY_NOT_FOUND);
		}

	}

	/**
	 * Sets the property’s value.
	 *
	 * @param	string	$name	Property’s name.
	 * @param	mixed	$value	Property’s value.
	 */
	public function __set(string $name, mixed $value): void {

		$this->$name = $value;

	}

	/**
	 * Start function, being executed before each method. Optionally implemented by inherited classes.
	 * 
	 * @throws	CriticalException if the layout file doesn’t exist.
	 */
	protected function _init(): void {}

	/**
	 * Adds a variable-item to the object array “vars”.
	 *
	 * @param	string	$name	Variable-item name.
	 * @param	mixed	$val	Variable-item value.
	 */
	public function assign($name, $val): void {

		$this->vars[$name] = $val;

	}

	/**
	 * Assigns the typed state object exposed to the layout.
	 */
	public function assignState(object $state): void {

		$this->state = $state;

	}

	/**
	 * Renders the layout file after executing the render() method.
	 *
	 * @param	string|null	$name	Layout file name without extension (.php).
	 * @return	void
	 * @throws	\Throwable			If an error occurs during render().
	 * @throws	CriticalException	If layout file doesn’t exist.
	 */
	final public function display(?string $name = null): void {

		try {

			Observability::trace('view.render', function (): void {
				$this->render();
			}, [
				'view' => static::class,
			]);

		} catch (\Throwable $e) {

			$this->modal(Translator::do('ERROR'), $e->getMessage(), 'error')->confirm(Translator::do('OK'));

			if ('default' != $this->layout) {
				$this->redirect();
			} else {
				$this->app->redirectToUserDefault();
			}

		}

		if (!$name) {
			$name = $this->layout;
		}

		$file = $this->modulePath .'/'. $this->scriptPath . $name .'.php';

		if (!file_exists($file)) {
			throw new CriticalException('Layout “' . $name . '” was not found');
		}

		// includes layout file
		Observability::trace('view.layout', function () use ($file): void {
			include $file;
		}, [
			'view' => static::class,
			'layout' => basename($file),
		]);

	}

	/**
	 * Sets the requested session state variable.
	 */
	final public function setState($name, $value) {

		$this->app->setState($name, $value);

	}

	/**
	 * Returns the requested session state variable.
	 *
	 * @param	string	$name	Variable’s name.
	 */
	final public function getState($name): mixed {

		return $this->app->getState($name);

	}

	/**
	 * Proxy function that returns a translated string.
	 *
	 * @param	string	$key	The language key.
	 * @param	string|\Stringable|int|float|array|null	$vars	List of parameters to bind on string (optional).
	 * @param	bool	$warning	Show a warning if the key is not found.
	 */
	public function lang(string $key, string|\Stringable|int|float|array|null $vars = null, bool $warning = true): string {

		return Translator::do($key, $vars, $warning);

	}

	/**
	 * Proxy function that prints a translated string.
	 *
	 * @param	string	$key	The language key.
	 * @param	string|\Stringable|int|float|array|null	$vars	List of parameters to bind on string (optional).
	 */
	public function _($key, $vars = null) {

		print Translator::do($key, $vars);

	}

	/**
	 * Returns the object of inherited class when called with id as first parameter.
	 *
	 * @param	string	$class	Expected object class type.
	 * @param	int|null	$pos	Position of the ID in the route parameters.
	 * @throws	AppException if the object is not loaded.
	 */
	protected function getObjectRequestedById(string $class, ?int $pos = null): ?ActiveRecord {

		// reads from url requested item id
		$itemId = Router::get($pos ? abs($pos) : 0);

		if (!$itemId) {
			throw new AppException($this->lang('NO_ID_OF_ITEM_TO_EDIT', $class), ErrorCodes::RECORD_NOT_FOUND);
		}

		$object = new $class($itemId);

		if (!$object->isLoaded()) {
			throw new AppException($this->lang('ID_OF_ITEM_TO_EDIT_IS_NOT_VALID', $class), ErrorCodes::RECORD_NOT_FOUND);
		}

		return $object;

	}

	/**
	 * Return the HTML code of pagination bar.
	 */
	public function getPaginationBar(): string {

		if (is_null($this->pagination->count)) {
			$logger = Logger::getInstance();
			$logger->warning('The “count” parameter needed for pagination has not been set');

		}

		return $this->pagination->render();

	}

	/**
	 * Determines whether the number of items displayed versus the number of items on the page
	 * requires the pagination bar.
	 */
	public function mustUsePagination(array $itemsToShow): bool {

		return (count($itemsToShow) >= $this->pagination->perPage or $this->pagination->page > 1);

	}

	/**
	 * Shortcut to print a “No data” message box.
	 */
	public function noData(?string $customMessage=null): void {

		Utilities::showNoDataAlert($customMessage);

	}

	/**
	 * Shortcut to print the pagination bar.
	 */
	public function printPaginationBar(): void {

		print $this->getPaginationBar();

	}

	/**
	 * Computes data and assigns values to layout.
	 */
	abstract protected function render(): void;

	/**
	 * Prints a sorting link and lets the table's stylesheet control header wrapping.
	 */
	public function sortable(string $title, int $ascOrder, int $descOrder): void {

		$router = Router::getInstance();

		print '<div>';

		// check if the title is uppercase and translate it
		if (strtoupper($title) == $title) {
			$title = $this->lang($title);
		}

		if ($ascOrder == $router->order) {

			print '<a href="' . $router->getOrderUrl($descOrder) . '">' . $title . '</a> <i class="fa fa-arrow-up"></i>';

		} else if ($descOrder == $router->order) {

			print '<a href="' . $router->getOrderUrl(0) . '">' . $title . '</a> <i class="fa fa-arrow-down"></i>';

		} else {

			print '<a href="' . $router->getOrderUrl($ascOrder) . '">' . $title . '</a>';

		}

		print '</div>';

	}

}
