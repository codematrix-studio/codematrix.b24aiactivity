import { Reflection, ajax, Loc } from 'main.core';
import { MessageBox } from 'ui.dialogs.messagebox';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

export class HistoryGrid {
    grid = null;
    gridActions = null;
    listUrl = null;
    detailUrl = null;

    constructor(options = {})
    {

        this.gridId = options.gridId;
        this.listUrl = options.listUrl;
        this.detailUrl = options.detailUrl;
        this.sliderOptions = options.sliderOptions;

        if (BX.Main.gridManager)
        {
            this.grid = BX.Main.gridManager.getInstanceById(this.gridId);
        }
    }

    open(url)
    {
        BX.SidePanel.Instance.open(url, this.sliderOptions);
    }

    create()
    {
        BX.SidePanel.Instance.open(this.listUrl + "?ID=0", this.sliderOptions);
    }

    delete(id) {
        MessageBox.confirm(
            Loc.getMessage('BUSINESS_AI_HELPER_HISTORY_TITLE_DELETE_CONTENT'),
            (messageBox, button) => {
                button.setWaiting();

                ajax.runAction(
                    'bestrank:businessaihelper.History.delete',
                    {
                        data: {
                            id,
                        },
                    },
                ).then(() => {
                    messageBox.close();
                    this.grid?.reload();
                }).catch((response) => {
                    if (response.errors) {
                        BX.UI.Notification.Center.notify({
                            content: BX.util.htmlspecialchars(response.errors[0].message),
                        });
                    }
                    messageBox.close();
                });
            },
            Loc.getMessage('BUSINESS_AI_HELPER_HISTORY_BUTTON_CONFIRM'),
            (messageBox) => messageBox.close(),
            Loc.getMessage('BUSINESS_AI_HELPER_HISTORY_BUTTON_BACK'),
        );
    }

}

namespace.HistoryGrid = HistoryGrid;