<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Api\Subsonic;

use stdClass;
use XMLWriter;

/**
 * Converts a response of the Subsonic API into XML or JSON
 *
 * Scalar values become attributes, arrays become child elements. A list creates one element per entry,
 * a list of scalars creates elements with the value as text (e.g. the "versions" of the extensions).
 * Empty lists have to be left out, an empty array is an element without content.
 *
 * @see https://opensubsonic.github.io/docs/responses/subsonic-response/
 */
final class Formatter
{
	public const NAMESPACE = 'http://subsonic.org/restapi';

	/**
	 * @param array $response Content of the "subsonic-response" element
	 */
	public function toXml(array $response): string
	{
		$writer = new XMLWriter();
		$writer->openMemory();
		$writer->startDocument('1.0', 'UTF-8');
		$writer->startElementNs(null, 'subsonic-response', self::NAMESPACE);
		$this->writeElement($writer, $response);
		$writer->endElement();
		$writer->endDocument();

		return $writer->outputMemory();
	}

	/**
	 * @param array $response Content of the "subsonic-response" element
	 */
	public function toJson(array $response): string
	{
		return json_encode(['subsonic-response' => $this->toObject($response)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
	}

	private function writeElement(XMLWriter $writer, array $element): void
	{
		// Attributes have to be written before any child element
		foreach ($element as $name => $value) {
			if (is_scalar($value)) {
				$writer->writeAttribute($name, $this->toString($value));
			}
		}

		foreach ($element as $name => $value) {
			if (!is_array($value)) {
				continue;
			}

			$entries = (!empty($value) && array_is_list($value)) ? $value : [$value];
			foreach ($entries as $entry) {
				if (is_array($entry)) {
					$writer->startElement($name);
					$this->writeElement($writer, $entry);
					$writer->endElement();
				} elseif ($entry !== null) {
					$writer->writeElement($name, $this->toString($entry));
				}
			}
		}
	}

	private function toString(bool|int|float|string $value): string
	{
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}

		return (string) $value;
	}

	private function toObject(array $element): array|stdClass
	{
		if (empty($element)) {
			return new stdClass();
		}

		$result = [];
		foreach ($element as $name => $value) {
			if ($value === null) {
				continue;
			}

			$result[$name] = is_array($value) ? $this->toObject($value) : $value;
		}

		return array_is_list($element) ? array_values($result) : $result;
	}
}
