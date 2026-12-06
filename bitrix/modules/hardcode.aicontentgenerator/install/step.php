<?php

if (!check_bitrix_sessid()) {
    return;
}

echo CAdminMessage::ShowNote(GetMessage('HCAIG_INSTALL_SUCCESS'));
