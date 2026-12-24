<?php

namespace Pair\Html\FormControls;

use DateTime;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Html\FormControl;
use Pair\Models\User;

/**
 * @property string|\DateTime|null $min
 * @property string|\DateTime|null $max
 */
class Time extends FormControl {

	private const BOUND_FORMAT = 'H:i';

	/**
	 * Minimum value accepted by the control.
	 */
	protected string|DateTime|null $min = null;

	/**
	 * Maximum value accepted by the control.
	 */
	protected string|DateTime|null $max = null;

	/**
	 * Set the minimum value for this control. It’s a chainable method.
	 *
	 * @param	string|DateTime	$minValue	If string, valid format is 'H:i'.
	 */
	public function min(string|DateTime $minValue): self {

		$this->min = is_a($minValue, 'DateTime')
			? $minValue->format(self::BOUND_FORMAT)
			: (string)$minValue;

		return $this;

	}

	/**
	 * Set the maximum value for this control. It’s a chainable method.
	 *
	 * @param	string|DateTime	$maxValue	If string, valid format is 'H:i'.
	 */
	public function max(string|DateTime $maxValue): self {

		$this->max = is_a($maxValue, 'DateTime')
			? $maxValue->format(self::BOUND_FORMAT)
			: (string)$maxValue;

		return $this;

	}

	/** Render the local time and its optional bounds. */
	public function render(): string {

		$ret = '<input ' . $this->nameProperty();
		$ret .= ' type="time"';

		if ($this->value) {
			$ret .= ' value="' . $this->value . '"';
		}

		if (!is_null($this->min)) {
			$bound = $this->min instanceof \DateTime ? $this->min->format(self::BOUND_FORMAT) : $this->min;
			$ret .= ' min="' . htmlspecialchars($bound, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		if (!is_null($this->max)) {
			$bound = $this->max instanceof \DateTime ? $this->max->format(self::BOUND_FORMAT) : $this->max;
			$ret .= ' max="' . htmlspecialchars($bound, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
		}

		$ret .= $this->processProperties() . ' />';

		return $ret;

	}

	/**
	 * Sets the value for this control. Chainable method.
	 *
	 * @param	string|int|float|DateTime|null	$value	Value to set.
	 */
	public function value(string|int|float|DateTime|null $value): static {

		if (is_a($value, 'DateTime')) {

			// Display local time without modifying the caller's DateTime.
			if (Env::get('UTC_DATE')) {
				$zone = User::current()?->getDateTimeZone() ?? Application::getTimeZone();
				$value = (clone $value)->setTimezone($zone);
			}

			$this->value = $value->format('H:i');

		} else {

			$this->value = (string)$value;

		}

		return $this;

	}

}