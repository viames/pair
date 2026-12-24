<?php

declare(strict_types=1);

namespace Pair\Core;

/**
 * Resolve legacy controller paths and manifest class names for web and API dispatch.
 *
 * @internal
 */
final class ModuleControllerResolver {

	/**
	 * Return a module controller file path when it exists.
	 *
	 * @param	string	$module	Module name.
	 */
	public static function file(string $module): ?string {

		$controllerFile = APPLICATION_PATH . '/modules/' . $module . '/controller.php';

		return FilesystemMetadata::fileExists($controllerFile) ? $controllerFile : null;

	}

	/**
	 * Return the controller class declared by a module manifest or the conventional fallback.
	 *
	 * @param	string	$module			Module name.
	 * @param	string	$defaultClass	Conventional controller class.
	 */
	public static function className(string $module, string $defaultClass): string {

		$manifestFile = APPLICATION_PATH . '/modules/' . $module . '/manifest.xml';

		if (!FilesystemMetadata::fileExists($manifestFile)) {
			return $defaultClass;
		}

		$previousErrorHandling = libxml_use_internal_errors(true);
		$manifest = simplexml_load_file($manifestFile, \SimpleXMLElement::class, LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previousErrorHandling);

		if (!$manifest instanceof \SimpleXMLElement || !isset($manifest->package)) {
			return $defaultClass;
		}

		// Pair v4 allows namespaced application controllers without breaking legacy modules.
		$controllerClass = trim((string)($manifest->package->controllerClass ?? ''));

		if ('' === $controllerClass && isset($manifest->package->options->controllerClass)) {
			$controllerClass = trim((string)$manifest->package->options->controllerClass);
		}

		if ('' === $controllerClass) {
			return $defaultClass;
		}

		$normalizedClass = ltrim($controllerClass, '\\');

		if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $normalizedClass)) {
			return $defaultClass;
		}

		return $normalizedClass;

	}

}
