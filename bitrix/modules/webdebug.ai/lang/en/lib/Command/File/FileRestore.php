<?php

$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_TITLE'] = 'Revert file change';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_DESCRIPTION'] = 'Restores a file from a change journal entry.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_PARAM_CHANGE_ID'] = 'Change journal entry ID.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_HINT_CONFLICT'] = 'Revert is not possible if the file has changed after the recorded operation.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_HINT_REVERTIBLE'] = 'Only operations with stored content and `REVERTIBLE=Y` can be reverted.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_PREVIEW_CHANGE_ID'] = 'Change ID';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_FOUND'] = 'Change journal entry was not found.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_SUCCESS'] = 'Only successfully completed operations can be reverted.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_REVERTIBLE'] = 'The operation does not support revert.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_ALREADY_REVERTED'] = 'The operation has already been reverted.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_ACCESS'] = 'Insufficient permissions to revert this operation.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_FILE'] = 'The operation has no file revision.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SCOPE'] = 'Reverting shared files is not supported yet.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SITE'] = 'The file belongs to another site.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_CONFLICT'] = 'The file has changed after the recorded operation.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SYMLINK'] = 'Symbolic links are not reverted.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_RIGHTS'] = 'Insufficient permissions to modify the file.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_WRITABLE'] = 'The file or directory is not writable.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_DELETE'] = 'Failed to delete the created file.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_STORED'] = 'File content was not stored.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SYNTAX'] = 'Restored PHP syntax is invalid: line #LINE# — #MESSAGE#.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_WRITE'] = 'Failed to write the file.';
