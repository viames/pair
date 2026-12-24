<?php

namespace Pair\Html\FormControls;

use Pair\Core\Logger;
use Pair\Helpers\Post;
use Pair\Html\FormControl;

/**
 * @property int|float|null $step
 * @property int|float|null $min
 * @property int|float|null $max
 */
class Number extends FormControl {

	/**
	 * Step value for number input controls.
	 */
	protected int|float|null $step = null;

	/**
	 * Minimum allowed length for value.
	 */
	protected int|float|null $min = null;

	/**
	 * Maximum allowed length for value.
	 */
	protected int|float|null $max = null;

	/**
	 * Set step value for input field of number type. Chainable method.
	 */
	public function step(int|float $value): self {

		$this->step = $value;
		return $this;

	}

	/**
	 * Set the minimum value for this control. Chainable method.
	 */
	public function min(int|float $minValue): self {

		$this->min = $minValue;
		return $this;

	}

	/**
	 * Set the maximum value for this control. Chainable method.
	 */
	public function max(int|float $maxValue): self {

		$this->max = $maxValue;
		return $this;

	}

	/**
	 * Renders and returns an HTML input form control.
	 */
	public function render(): string {

		$ret = '<input ' . $this->nameProperty();
		
		// PHP 8 converts floats independently of LC_NUMERIC.
		$ret .= ' type="number" value="' . htmlspecialchars((string)$this->value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';

		if (!is_null($this->min)) {
			$ret .= ' min="' . (string)$this->min . '"';
		}

		if (!is_null($this->max)) {
			$ret .= ' max="' . (string)$this->max . '"';
		}

		// set minlength attribute
		if ($this->minLength) {
			$ret .= ' minlength="' . (int)$this->minLength . '"';
		}

		// set maxlength attribute
		if ($this->maxLength) {
			$ret .= ' maxlength="' . (int)$this->maxLength . '"';
		}

		// set step attribute
		if ($this->step) {
			$ret .= ' step="' . (string)$this->step . '"';
		}

		$ret .= $this->processProperties() . ' />';

		return $ret;

	}

	/**
	 * Validates this control against empty values, minimum length, maximum length,
	 * and returns true if is all set checks pass.
	 */
	public function validate(): bool {

		$value = Post::get($this->name, 'raw', '');
		$valid	= true;

		$logger = Logger::getInstance();

		if ('' === $value and !$this->required) {
			return true;
		}

		if (!is_numeric($value)) {
			$logger->notice('Control validation on field “' . $this->name . '” has failed (number required)');
			return false;
		}

		if (null !== $this->min and $value < $this->min) {
			$logger->notice('Control validation on field “' . $this->name . '” has failed (min=' . $this->min . ')');
			$valid = false;
		}

		if (null !== $this->max and $value > $this->max) {
			$logger->notice('Control validation on field “' . $this->name . '” has failed (max=' . $this->max . ')');
			$valid = false;
		}

		// check validity of minlength attribute
		if ($this->minLength and strlen((string)$value) < $this->minLength) {
			$logger->notice('Control validation on field “' . $this->name . '” has failed (minLength=' . $this->minLength . ')');
			$valid = false;
		}

		// check validity of maxlength attribute
		if ($this->maxLength and strlen((string)$value) > $this->maxLength) {
			$logger->notice('Control validation on field “' . $this->name . '” has failed (maxLength=' . $this->maxLength . ')');
			$valid = false;
		}

		return $valid;

	}

}