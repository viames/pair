<?php

namespace Pair\Html\FormControls;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Html\FormControl;
use Pair\Models\User;

/**
 * @property-read string|Datetime|null $min
 * @property-write string|Datetime|\DateTime|null $min
 * @property-read string|Datetime|null $max
 * @property-write string|Datetime|\DateTime|null $max
 */
class Month extends FormControl {

	private const BOUND_FORMAT = 'Y-m';

	/**
	 * Minimum value accepted by the control.
	 */
	protected string|Datetime|null $min = null;

	/**
	 * Maximum value accepted by the control.
	 */
	protected string|Datetime|null $max = null;

	/**
	 * Set the minimum value for this control. It’s a chainable method.
	 *
	 * @param	string|\DateTime	$minValue	If string, valid format is 'Y-m'.
	 */
	public function min(string|\DateTime $minValue): self {

		$this->min = is_a($minValue, 'DateTime')
			? $minValue->format(self::BOUND_FORMAT)
			: (string)$minValue;

		return $this;

	}

	/**
	 * Set the maximum value for this control. It’s a chainable method.
	 *
	 * @param	string|\DateTime	$maxValue	If string, valid format is 'Y-m'.
	 */
	public function max(string|\DateTime $maxValue): self {

		$this->max = is_a($maxValue, 'DateTime')
			? $maxValue->format(self::BOUND_FORMAT)
			: (string)$maxValue;

		return $this;

	}

	public function render(): string {

		$ret = '<input ' . $this->nameProperty();
		$ret .= ' type="month"';

		if ($this->value) {
			$ret .= ' value="' . $this->value . '"';
		}

		if (!is_null($this->min)) {
			$ret .= ' min="' . htmlspecialchars((string)$this->min, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		if (!is_null($this->max)) {
			$ret .= ' max="' . htmlspecialchars((string)$this->max, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		$ret .= $this->processProperties() . ' />';

		return $ret;

	}

	/**
	 * Sets the value for this control. Chainable method.
	 *
	 * @param	string|int|float|\DateTime|null	$value	Value to set.
	 */
	public function value(string|int|float|\DateTime|null $value): static {

		if (is_a($value, '\DateTime')) {

			// Format in the user's zone without changing the caller's DateTime.
			if (Env::get('UTC_DATE')) {
				$zone = User::current()?->getDateTimeZone() ?? Application::getTimeZone();
				$value = (clone $value)->setTimezone($zone);
			}

			$this->value = $value->format('Y-m');

		} else {

			$this->value = (string)$value;

		}

		return $this;

	}

}