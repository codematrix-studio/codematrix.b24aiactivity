<?php

declare(strict_types=1);

namespace WD\AI\Http\Handler;

use ZipArchive;

use WD\AI\Http\Document;
use WD\AI\Http\Format;
use WD\AI\Http\Response;

/**
 * Extracts text from DOCX and ODT documents.
 */
final class WordHandler extends AbstractOfficeHandler
{
	/**
	 * @param Response $response
	 * @param Format $format
	 * @return Document
	 */
	public function handle(Response $response, Format $format): Document
	{
		$text = $this->withArchive(
			$response,
			fn(ZipArchive $archive): string => $format === Format::Docx
				? $this->readDocx($archive)
				: $this->readOdt($archive)
		);

		return new Document($format, $text);
	}

	/**
	 * @return string
	 */
	private function readDocx(ZipArchive $archive): string
	{
		return $this->render($this->readEntry($archive, 'word/document.xml'), [
			'#<\s*w:tab\b[^>]*/>#iu' => "\t",
			'#<\s*w:br\b[^>]*/>#iu' => "\n",
			'#<\s*/\s*w:p\s*>#iu' => "\n",
			'#<\s*/\s*w:tc\s*>#iu' => "\t",
			'#<\s*/\s*w:tr\s*>#iu' => "\n",
		]);
	}

	/**
	 * @return string
	 */
	private function readOdt(ZipArchive $archive): string
	{
		return $this->render($this->readEntry($archive, 'content.xml'), [
			'#<\s*text:tab\b[^>]*/>#iu' => "\t",
			'#<\s*text:line-break\b[^>]*/>#iu' => "\n",
			'#<\s*/\s*text:p\s*>#iu' => "\n",
			'#<\s*/\s*text:h\s*>#iu' => "\n",
			'#<\s*/\s*table:table-cell\s*>#iu' => "\t",
			'#<\s*/\s*table:table-row\s*>#iu' => "\n",
		]);
	}
}
