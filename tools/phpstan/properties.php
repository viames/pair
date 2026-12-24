<?php

declare(strict_types=1);

namespace Pair\Tests\Analysis;

use Pair\Core\Application;
use Pair\Core\Router;
use Pair\Html\FormControls\Date;
use Pair\Html\FormControls\Number;
use Pair\Html\Pagination;
use Pair\Models\ApiToken;
use Pair\Models\Locale;
use Pair\Models\Module;
use Pair\Models\Template;
use Pair\Models\User;
use Pair\Orm\ActiveRecord;
use Pair\Orm\Query;

use function PHPStan\Testing\assertType;

/** Check public magic access from a consumer scope. PHPStan analyses this file without executing it. */
function propertyTypes(
	Application $app,
	Router $router,
	Pagination $pagination,
	User $user,
	Locale $locale,
	Module $module
): void {

	assertType('Pair\Models\User|null', $app->currentUser);
	assertType('string', $app->langCode);
	assertType('string|null', $router->module);
	assertType('bool', $router->raw);
	assertType('int', $pagination->start);
	assertType('int', $pagination->limit);
	assertType('float', $pagination->pages);
	assertType('int|null', $user->id);
	assertType('string', $user->fullName);
	assertType('string|null', $user->groupName);
	assertType('DateTime|null', $user->lastLogin);
	assertType('Pair\Models\Language|null', $locale->getLanguage());
	assertType('Pair\Models\Country|null', $locale->getCountry());
	assertType('DateTime|null', $module->dateReleased);

	// External assignment accepts values that the ORM converts before storing.
	$user->groupId = '42';
	$user->enabled = 1;
	$user->lastLogin = '2026-03-01 10:15:00';
	$module->dateReleased = '2026-03-01';
	$app->currentUser = $user;
	$pagination->perPage = 25;

}

/** Each control adds its own fields to the shared magic accessors. */
function controlProperties(Date $date, Number $number): void {

	assertType('string', $date->name);
	assertType('Pair\Html\FormControls\Datetime|string|null', $date->min);
	$date->max = new \DateTime('2026-03-31');
	assertType('float|int|null', $number->step);
	$date->min = '2026-03-01';
	$number->step = 0.5;

}

/** A model query exposes the same properties as a record loaded directly. */
function queryProperties(): void {

	assertType('Pair\Models\User|null', User::query()->firstWhere('id', 1));
	assertType('string', User::query()->firstOrFail()->fullName);
	assertType('stdClass|null', (new Query('users'))->first());

	$query = Query::table('users');
	$query->setModel(User::class);
	assertType('Pair\Models\User|null', $query->first());

	// A later factory call creates a separate builder.
	$rebound = User::query()->setModel(Locale::class);
	assertType('Pair\Models\Locale|null', $rebound->first());
	assertType('Pair\Models\User|null', User::query()->first());

}

/** CSV setters normalize strings and null to arrays before later reads. */
function templatePalette(Template $template): void {

	assertType('array', $template->palette);
	$template->palette = '938811,123789';
	$template->palette = null;

}

/** Model metadata is available without making model-specific columns universal. */
function recordMetadata(ActiveRecord $record, ApiToken $token): void {

	assertType('DateTime|null', $token->createdAt);
	assertType('list<string>', $record->keyProperties);
	assertType('bool', $record->loadedFromDb);

}
