import {Reflection} from 'main.core';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

export class HistoryDetail {

    static downloadLogFile(id) {
        BX.ajax.runAction('bestrank:businessaihelper.History.downloadLogFile', {
            mode: 'class',
            data: {historyId:id},
        }).then(function (response) {
            const blob = new Blob([response.data], {type: 'application/json'});
            const blobUrl = URL.createObjectURL(blob);
            const aElement = document.createElement('a');
            aElement.setAttribute('download', 'aiHistory' + id + '.log');
            aElement.href = blobUrl;
            aElement.click();
            URL.revokeObjectURL(blobUrl);
        });

    }

}

namespace.HistoryDetail = HistoryDetail;