<?php

$MESS['HELP'] = "Usage: php cli.php <command> [options]\n\n"
	. "Commands:\n"
	. "  module:info   Show module and environment information\n"
	. "  db:update     Create missing module tables\n"
	. "  tables:show   Print SQL schema of module tables\n"
	. "  tables:dump   Write SQL schema to install.sql and uninstall.sql\n"
	. "  commands:list List registered commands\n"
	. "  commands:all  Print the full command catalog as JSON\n"
	. "  commands:tree Print commands as a group tree\n"
	. "  commands:show Print one command metadata: commands:show <id>\n"
	. "  commands:run  Execute a command: commands:run <id> --mode=plan|action --params='{}'\n"
	. "                Add --dry-run to check only, --trace to print the debug report\n"
	. "  provider:key  Save the integration API key: provider:key <id> [--key=VALUE]"
	. " [--from-env=NAME] [--from-file=PATH] [--delete]\n"
	. "  provider:check Send a test request: provider:check [id]\n"
	. "  provider:models List integration models: provider:models <id> [--refresh]\n\n"
	. "Options:\n"
	. "  --site=<id>   Bitrix site ID\n"
	. "  --lang=<id>   Language ID, defaults to en\n"
	. "  --ru          Print messages in Russian\n"
	. "  --user=<id>   User ID for logs\n"
	. "  --debug       Enable debug mode\n"
	. "  --verbose     Enable verbose output\n"
	. "  --help        Show this help\n";
$MESS['MODULE_LABEL'] = 'Module: #ID#';
$MESS['VERSION_LABEL'] = 'Version: #VERSION#';
$MESS['PHP_LABEL'] = 'PHP: #VERSION#';
$MESS['DOCUMENT_ROOT_LABEL'] = 'Document root: #PATH#';
$MESS['DB_UNAVAILABLE'] = 'Database connection is not available.';
$MESS['SCHEMA_NOT_FOUND'] = 'Schema file is not found: #FILE#';
$MESS['TABLES_UPDATED'] = 'Module tables are up to date.';
$MESS['SCHEMA_WRITE_FAILED'] = 'Failed to write SQL schema files.';
$MESS['SCHEMA_WRITTEN'] = 'SQL schema is written.';
$MESS['COMMAND_NOT_FOUND'] = 'Command not found: #ID#';
$MESS['ADMIN_ONLY'] = 'Only administrators can run commands.';
$MESS['PARAMS_JSON'] = 'Parameter --params must be a JSON object.';
$MESS['MODE_REQUIRED'] = 'Parameter --mode=plan|action is required.';
$MESS['EXECUTION_FAILED'] = 'Execution failed: #ERROR#';
$MESS['KEY_USAGE'] = "Usage: php cli.php provider:key <id> [--key=VALUE] [--from-env=NAME] [--from-file=PATH] [--delete]";
$MESS['KEY_DELETED'] = 'Key deleted for #ID#.';
$MESS['ENV_EMPTY'] = 'Environment variable #NAME# is empty.';
$MESS['KEY_FILE_UNREADABLE'] = 'Key file is not readable: #FILE#';
$MESS['KEY_PROMPT'] = 'API key for #ID#: ';
$MESS['KEY_SINGLE_LINE'] = 'The key must be a single line.';
$MESS['KEY_INVALID'] = 'The key must be one line without spaces or line breaks.';
$MESS['INTEGRATION_NOT_FOUND'] = 'Integration not found: #ID#';
$MESS['KEY_SAVED'] = 'Key saved for #ID#.';
$MESS['PROBE_PROMPT'] = 'Answer with one word: pong';
$MESS['MODELS_USAGE'] = 'Usage: php cli.php provider:models <id> [--refresh]';
$MESS['UNKNOWN_COMMAND'] = 'Unknown command: #COMMAND#';
