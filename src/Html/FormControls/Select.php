<?php

namespace Pair\Html\FormControls;

use Pair\Core\Logger;
use Pair\Exceptions\ErrorCodes;
use Pair\Exceptions\PairException;
use Pair\Helpers\Post;
use Pair\Helpers\Translator;
use Pair\Html\FormControl;
use Pair\Html\UiTheme;
use Pair\Orm\Collection;

class Select extends FormControl {

	/**
	 * Items list of \stdClass objs with value and text attributes.
	 */
	private array $list = [];

	/**
	 * Flag to enable this control to multiple values.
	 */
	private bool $multiple = false;

	/**
	 * If populated with text, add an empty option before the list of values.
	 */
	private ?string $emptyOption = null;

	/**
	 * Check whether this select control has options.
	 */
	public function hasOptions(): bool {

		return count($this->list) > 0;

	}

	/**
	 * Populates select control with an object array. Each object must have properties
	 * for value and text. If property text includes a couple of round parenthesys, will
	 * invoke a function without parameters. It’s a chainable method.
	 * 
	 * @param	array|Collection	$list	Associative array [value=>label] or object list [{value,label,attributes}].
	 * @param	string|null	$propertyValue	Name of property’s value.
	 * @param	string|null	$propertyText	Name of property’s text or an existent object function.
	 * @param	string[]|null	$propertyAttributes	Object property names to expose as option attributes.
	 */
	public function options(array|Collection $list, ?string $propertyValue = null, ?string $propertyText = null, ?array $propertyAttributes = null): self {

		$allowedValues = ['string','integer','double'];

		// check if associative array
		if (is_array($list) and in_array(gettype(reset($list)), $allowedValues)) {

			$objectList = [];

			// convert associative array to a stdClass array
			foreach ($list as $value=>$text) {
				$object = new \stdClass();
				$object->value = $value;
				$object->text = (string)$text;
				$objectList[] = $object;
			}

			$list = $objectList;

			$propertyValue = 'value';
			$propertyText = 'text';

		}

		// for each item of the list, add an option
		foreach ($list as $opt) {

			if (!$propertyValue or !$propertyText) {
				throw new PairException($this->name . ' select control requires a property for value and text', ErrorCodes::MALFORMED_SELECT);
			}

			$option = new \stdClass();
			$option->value = $opt->$propertyValue;
			$option->attributes = [];

			foreach ($propertyAttributes ?? [] as $pa) {
				$option->attributes[] = ['name' => $pa, 'value' => $opt->$pa];
			}

			// check whether the propertyText is a function call
			if (false !== strpos($propertyText,'()') and strpos($propertyText,'()')+2 == strlen($propertyText)) {
				$functionName = substr($propertyText, 0, strrpos($propertyText,'()'));
				$option->text = $opt->$functionName();
			} else {
				$option->text = $opt->$propertyText;
			}

			$this->list[] = $option;

		}

		return $this;

	}

	/**
	 * Populate the control with option groups. Each group contains option objects
	 * with value and text properties.
	 * 
	 * @param	object[]	$list	Option groups with a group label and a list of options.
	 */
	public function grouped(array $list): self {

		$this->list = $list;

		return $this;

	}

	/**
	 * Adds a null value as first item. Chainable method.
	 * 
	 * @param	string|null	$text	Option text for first null value.
	 */
	public function empty(?string $text = null): self {

		$this->emptyOption = is_null($text) ? Translator::do('SELECT_NULL_VALUE') : $text;

		return $this;

	}

	/**
	 * Enables this select control to accept multiple choises. Chainable method.
	 */
	public function multiple(): self {

		$this->multiple = true;
		return $this;

	}

	/**
	 * Renders a Select field tag as HTML code.
	 */
	public function render(): string {

		$options = $this->list;

		// add an initial line to the options of this select
		if (null !== $this->emptyOption) {
			$option			= new \stdClass();
			$option->value	= '';
			$option->text	= ($this->disabled or $this->readonly) ? '' : $this->emptyOption;
			$options = array_merge([$option], $options);
		}

		$ret = '<select ' . $this->nameProperty();

		if ($this->multiple) {
			$ret .= ' multiple';
		}

		$ret .= $this->processProperties() . ">\n";

		// build each option
		foreach ($options as $item) {

			// recognize optgroup
			if (isset($item->list) and is_array($item->list) and count($item->list)) {

				$ret .= '<optgroup label="' . htmlspecialchars(isset($item->group) ? (string)$item->group : '') . "\">\n";
				foreach ($item->list as $option) {
					$ret .= $this->renderOption($option);
				}
				$ret .= "</optgroup>\n";

			} else {

				$ret .= $this->renderOption($item);

			}

		}

		$ret .= "</select>\n";

		$wrapperClasses = UiTheme::selectWrapperClasses($this->multiple);

		if ($wrapperClasses) {
			return '<div class="' . htmlspecialchars($wrapperClasses) . '">' . $ret . '</div>';
		}

		return $ret;

	}

	/**
	 * Renders an option tag as HTML code.
	 */
	private function renderOption(\stdClass $option): string {

		if (!isset($option->value, $option->text)) {
			return '';
		}

		// Compare the exact strings submitted by HTML, including leading zeroes.
		$selected = '';
		foreach ((array)$this->value as $value) {
			if ((string)$value === (string)$option->value) {
				$selected = ' selected="selected"';
				break;
			}
		}

		$attributes = '';
		foreach ($option->attributes ?? [] as $attribute) {
			$attributes .= ' ' . $attribute['name'] . '="' .
				htmlspecialchars((string)$attribute['value'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		return '<option value="' . htmlspecialchars((string)$option->value) . '"' . $selected . $attributes . '>' .
			htmlspecialchars((string)$option->text) . "</option>\n";

	}

	/**
	 * Validates this control and returns true if is valid.
	 */
	public function validate(): bool {

		$input = Post::get($this->name, 'raw');

		if (is_array($input) and !$this->multiple) {
			$valid = false;
		} else if (null === $input or [] === $input) {
			$valid = (!$this->required and ($this->multiple or $this->acceptsValues([''])));
		} else {
			$valid = $this->acceptsValues((array)$input);
		}

		if (!$valid) {
			Logger::getInstance()->notice('Control validation on field “' . $this->name . '” has failed (invalid selection)');
		}

		return $valid;

	}

	/** Check every submitted value against the rendered options, including groups. */
	private function acceptsValues(array $values): bool {

		$allowed = null !== $this->emptyOption ? ['' => true] : [];
		foreach ($this->list as $item) {
			$options = isset($item->list) && is_array($item->list) ? $item->list : [$item];
			foreach ($options as $option) {
				if (isset($option->value, $option->text)) {
					$allowed[(string)$option->value] = true;
				}
			}
		}

		foreach ($values as $value) {
			if (!is_scalar($value) or ('' === (string)$value and $this->required)) {
				return false;
			}
			if ($this->list and !isset($allowed[(string)$value])) {
				return false;
			}
		}

		return true;

	}

	/**
	 * Set value or multiple values.
	 */
	public function value(string|int|float|\DateTime|array|null $value): static {

		if (is_array($value)) {

			// special behavior for array values
			$this->value = $value;

		} else {

			parent::value($value);

		}

		return $this;

	}

}
