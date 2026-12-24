<?php

namespace Pair\Html\FormControls;

use Pair\Core\Application;
use Pair\Core\Env;
use Pair\Helpers\Post;
use Pair\Helpers\Translator;
use Pair\Html\FormControl;
use Pair\Models\User;

/**
 * @property string $datetimeFormat
 * @property-read string|Datetime|null $min
 * @property-write string|Datetime|\DateTime|null $min
 * @property-read string|Datetime|null $max
 * @property-write string|Datetime|\DateTime|null $max
 */
class Datetime extends FormControl {

	/**
	 * Default datetime format.
	 */
	protected string $datetimeFormat = 'Y-m-d\TH:i:s';

	private const BOUND_FORMAT = 'Y-m-d\TH:i:s';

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

		if (Post::usingCustomDatetimepicker() and Translator::do('FORM_DATETIME_FORMAT')) {
			$this->datetimeFormat(Translator::do('FORM_DATETIME_FORMAT'));
		}

	}

	/**
	 * Set datetime format. Chainable method.
	 *
	 * @param	string	$format	Datetime format.
	 */
	public function datetimeFormat(string $format): self {

		$this->datetimeFormat = $format;
		return $this;

	}

	/**
	 * Set the minimum value for this control. It’s a chainable method.
	 *
	 * @param	string|\DateTime	$minValue	If string, valid format is 'Y-m-d H:i:s'.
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
	 * @param	string|\DateTime	$maxValue	If string, valid format is 'Y-m-d H:i:s'.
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

		$type = Post::usingCustomDatetimepicker() ? 'datetime' : 'datetime-local';
		$value = is_a($this->value, 'DateTime') ? $this->value->format($this->datetimeFormat) : (string)$this->value;
		$ret .= ' type="' . $type . '" value="' . htmlspecialchars($value) . '"';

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

			$this->value = $value->format($this->datetimeFormat);

		} else {

			$this->value = (string)$value;

		}

		return $this;

	}

}