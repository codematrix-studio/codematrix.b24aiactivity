<?php

declare(strict_types=1);

namespace WD\AI\Http;

/**
 * Supported response formats of an HTTP request.
 */
enum Format: string
{
	case Html = 'html';

	case Text = 'text';

	case Csv = 'csv';

	case Json = 'json';

	case Xml = 'xml';

	case Docx = 'docx';

	case Odt = 'odt';

	case Xlsx = 'xlsx';

	case Ods = 'ods';

	case Pptx = 'pptx';

	case Odp = 'odp';
}
