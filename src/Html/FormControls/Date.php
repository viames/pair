<?php

namespace Pair\Html\FormControls;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Helpers\Post;
use Pair\Helpers\Translator;
use Pair\Html\FormControl;
use Pair\Models\User;

/**
 * @property string $dateFormat
 * @property-read string|Datetime|null $min
 * @property-write string|Datetime|\DateTime|null $min
 * @property-read string|Datetime|null $max
 * @property-write string|Datetime|\DateTime|null $max
 */
class Date extends FormControl {

	/**
	 * Default date format.
	 */
	protected string $dateFormat = 'Y-m-d';

	private const BOUND_FORMAT = 'Y-m-d';

	/**
	 * Minimum value accepted by the control.
	 */
	protected string|Datetime|null $min = null;

	/**
	 * Maximum value accepted by the control.
	 */
	protected string|Datetime|null $max = null;

	/**
	 * Extends parent constructor in order to sets default type to text.
	 *
	 * @param	string	$name	Control name.
	 * @param	array	$attributes	Additional attributes (tag=>value).
	 */
	public function __construct(string $name, array $attributes = []) {

		parent::__construct($name, $attributes);

		if (Post::usingCustomDatepicker() and Translator::do('FORM_DATE_FORMAT')) {
			$this->dateFormat(Translator::do('FORM_DATE_FORMAT'));
		}

	}

	/**
	 * Set date format. Chainable method.
	 *
	 * @param	string	$format	Date format.
	 */
	public function dateFormat(string $format): self {

		$this->dateFormat = $format;
		return $this;

	}

	/**
	 * Set the minimum value for this control. It’s a chainable method.
	 *
	 * @param	string|\DateTime	$minValue	If string, valid format is 'Y-m-d'.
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
	 * @param	string|\DateTime	$maxValue	If string, valid format is 'Y-m-d'.
	 */
	public function max(string|\DateTime $maxValue): self {

		$this->max = is_a($maxValue, 'DateTime')
			? $maxValue->format(self::BOUND_FORMAT)
			: (string)$maxValue;

		return $this;

	}

	/**
	 * Renders and returns an HTML input form control.
	 */
	public function render(): string {

		$ret = '<input ' . $this->nameProperty();

		$value = is_a($this->value, 'DateTime') ? $this->value->format($this->dateFormat) : (string)$this->value;
		$ret .= ' type="date" value="' . htmlspecialchars($value) . '"';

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

			$this->value = $value->format($this->dateFormat);

		} else {

			$this->value = (string)$value;

		}

		return $this;

	}

}