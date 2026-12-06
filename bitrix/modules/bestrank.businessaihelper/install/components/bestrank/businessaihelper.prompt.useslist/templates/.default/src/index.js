import { Reflection, ajax, Loc } from 'main.core';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

export class PromptUsesList {
    promptId = null;
    modelId = null;
    serviceUrl = null;
    gridId = null;
    constructor(options = {})
    {

        this.gridId = options.gridId;
        this.promptId = options.promptId;
        this.serviceUrl = options.serviceUrl;
        if (BX.Main.gridManager)
        {
            this.grid = BX.Main.gridManager.getInstanceById(this.gridId);
        }

        BX.Event.EventEmitter.subscribe('Grid::beforeRequest', this.handleOnBeforeGridRequest.bind(this));
    }

    handleOnBeforeGridRequest (event) {

        const [, gridData] = event.getData();
        if (!this.gridId.includes(gridData.gridId) || gridData.listElementDetailDataUpdated)
            return;

        let url = new BX.Uri(gridData.url);

        url.setPath(this.serviceUrl);
        if (gridData.method === 'GET') {

            url.setQueryParam('PARAMS[params][GRID_ID]', gridData.gridId);
            url.setQueryParam('PARAMS[params][PROMPT_ID]', this.promptId);
            url.setQueryParam('PARAMS[params][MODEL_ID]', this.modelId);
            url.setQueryParam('PARAMS[params][SERVICE_URL]', this.serviceUrl);
        } else {
            gridData.data['PARAMS'] = {
                'params': {
                    'GRID_ID': gridData.gridId,
                    'PROMPT_ID': this.promptId,
                    'MODEL_ID': this.modelId,
                    'SERVICE_URL': this.serviceUrl
                }
            };
                }
        gridData.url = url.toString();
        gridData.listElementDetailDataUpdated = true;
    }

}

namespace.PromptUsesList = PromptUsesList;