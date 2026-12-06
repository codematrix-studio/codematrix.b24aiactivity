<?php

$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_TITLE'] = 'Откат изменения файла';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_DESCRIPTION'] = 'Восстанавливает файл по записи журнала изменений.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_PARAM_CHANGE_ID'] = 'ID записи журнала изменений.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_HINT_CONFLICT'] = 'Откат невозможен, если файл уже изменили после записанной операции.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_HINT_REVERTIBLE'] = 'Откатываются только операции с сохранённым содержимым и признаком `REVERTIBLE=Y`.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_PREVIEW_CHANGE_ID'] = 'ID изменения';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_FOUND'] = 'Запись журнала не найдена.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_SUCCESS'] = 'Откатывать можно только успешно выполненные операции.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_REVERTIBLE'] = 'Операция не поддерживает откат.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_ALREADY_REVERTED'] = 'Операция уже откачена.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_ACCESS'] = 'Недостаточно прав для отката этой операции.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_FILE'] = 'Для операции нет файловой ревизии.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SCOPE'] = 'Откат общих файлов пока не поддерживается.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SITE'] = 'Файл относится к другому сайту.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_CONFLICT'] = 'Файл изменился после записанной операции.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SYMLINK'] = 'Символические ссылки не откатываются.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_RIGHTS'] = 'Недостаточно прав для изменения файла.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_WRITABLE'] = 'Файл или каталог недоступен для записи.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_DELETE'] = 'Не удалось удалить созданный файл.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_NOT_STORED'] = 'Содержимое файла не сохранено.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_SYNTAX'] = 'PHP-синтаксис восстановленного файла некорректен: строка #LINE# — #MESSAGE#.';
$MESS['WD_AI_COMMAND_FILE_FILE_RESTORE_ERROR_WRITE'] = 'Не удалось записать файл.';
