<?php

namespace Pair\Html;

/**
 * Build and render the ordered page assets collected by Application.
 *
 * @internal
 */
final class PageAssets {

	/** Build the script descriptor in the order expected by legacy templates. */
	public static function scriptFile(string $src, bool $defer, bool $async, array $attribs): \stdClass {

		// the script object
		$script = new \stdClass();

		$script->src = $src;

		if ($defer) {
			$script->defer = true;
		}
		if ($async) {
			$script->async = true;
		}

		// list of valid type attributes
		$validTypes = ['text/javascript','text/ecmascript','application/javascript','application/ecmascript'];

		if (isset($attribs['type']) and in_array($attribs['type'], $validTypes)) {
			$script->type = $attribs['type'];
		}

		foreach (['integrity', 'crossorigin', 'charset'] as $name) {
			if (isset($attribs[$name]) and strlen(trim($attribs[$name]))) {
				$script->$name = $attribs[$name];
			}
		}

		return $script;

	}

	/** Render configuration, external files, inline code and optional notifications in order. */
	public static function scripts(array $toastConfig, array $files, array $content, ?string $notifications): string {

		$pageScripts = '<script>window.PairToastConfig = ' . json_encode($toastConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>' . "\n";

		// collect script files
		foreach ($files as $file) {

			// initialize attributes render
			$attribsRender = '';

			// render each attribute based on its variable type (string or boolean)
			foreach ($file as $tag => $value) {
				$attribsRender .= ' ' . (is_bool($value) ? $tag : $tag . '="' . htmlspecialchars((string)$value) . '"');
			}

			// add each script
			$pageScripts .= '<script' . $attribsRender . '></script>' . "\n";

		}

		// collect plain text scripts
		if (count($content) or null !== $notifications) {

			$pageScripts .= "<script defer>\n";

			foreach ($content as $s) {
				$pageScripts .= $s ."\n";
			}

			// add modal and toasts
			if (null !== $notifications) {
				$pageScripts .= "document.addEventListener('DOMContentLoaded', function() {\n";
				$pageScripts .= $notifications;
				$pageScripts .= "});\n";
			}

			$pageScripts .= "</script>";

		}

		return $pageScripts;

	}

	/** Render stylesheets before manifest links. */
	public static function styles(array $cssFiles, array $manifestFiles): string {

		$pageStyles = '';

		// collect stylesheets
		foreach ($cssFiles as $href) {

			$pageStyles .= '<link rel="stylesheet" href="' . $href . '">' . "\n";

		}

		// collect manifest
		foreach ($manifestFiles as $href) {

			$pageStyles .= '<link rel="manifest" href="' . $href . '">' . "\n";

		}

		return $pageStyles;

	}

}
