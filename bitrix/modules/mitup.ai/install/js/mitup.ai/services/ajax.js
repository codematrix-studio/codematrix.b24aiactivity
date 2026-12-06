window.Mitup = window.Mitup || {};

Mitup.Services = {
    fetchElementInfo: function(id, type) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.infoElement', {
            data: {
                id: id,
                type: type
            }
        });
    },

    fetchAllElementInfo: function(id, type) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.infoElementAll', {
            data: {
                id: id,
                type: type
            }
        });
    },

    getNewTasks: function(){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getNewTasks');
    },

    getInfoByTask: function(id) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getInfoByTask', {
            data: {
                id: id,
            }
        });
    },

    deleteTask: function(id) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.deleteTask', {
            data: {
                id: id,
            }
        });
    },

    deleteElements: function(ids) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.deleteElements', {
            data: {
                ids: ids,
            }
        });
    },

    stopElements: function(ids) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.stopElements', {
            data: {
                ids: ids,
            }
        });
    },

    fetchColumns: function(globalData) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getColumns', {
            data: { 
                globalData: globalData 
            }
        });
    },

    getGrid: function(data) {
        BX.Event.EventEmitter.setMaxListeners(50);
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getGrid', {
            data : {
                grid: data
            }
        });
    },

    fetchResponse: function(params){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getResponse', {
            data: params
        });
    },
    
    fetchStartGeneration: function(params){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.startGeneration', {  
            data: params          
        });
    },

    fetchRegeneration: function(params){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.regeneration', {
            data: { data: params }
        });
    },

    setModel: function(model){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.setModel', {  
            data: {
                model: model
            },          
        });
    },

    fetchSetValue: function(params){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.setValue', {  
            data: params          
        });
    },

    fetchSetValues: function(items){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.setValues', {
            data: { items: items }
        });
    },

    saveTemplate: function(templateContent, templateId, model){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.saveTemplate', {  
            data: {
                template: templateContent,
                model: model,
                templateId: templateId
            }          
        });
    },

    getUniquenessTasks: function(){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getUniquenessTasks');
    },

    getUniquenessByTask: function(taskId){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getUniquenessByTask', {
            data: {
                idTask: taskId
            }
        });
    },

    fetchUniquenessColumns: function(globalData) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getUniquenessColumns', {
            data: { 
                globalData: globalData 
            }
        });
    },

    getUniquenessGrid: function(data) {
        BX.Event.EventEmitter.setMaxListeners(50);
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getUniquenessGrid', {
            data : {
                grid: data
            }
        });
    },

    deleteUniquenessTask: function(taskId){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.deleteUniquenessTask', {
            data: {
                idTask: taskId
            }
        });
    },

    deleteUniquenessRecords: function(ids){
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.deleteUniquenessRecords', {
            data: {
                ids: ids
            }
        });
    },

    getSelection: function(params) {
        return BX.ajax.runAction('mitup:ai.modal.ModalActions.getSelection', {
            data: params || {}
        });
    },
};
