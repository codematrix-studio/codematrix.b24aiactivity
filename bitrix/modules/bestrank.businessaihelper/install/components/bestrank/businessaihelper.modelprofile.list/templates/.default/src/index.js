import {Reflection, ajax, Loc} from 'main.core';
import {MessageBox} from 'ui.dialogs.messagebox';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

export class ModelProfileList {
    grid = null;
    gridActions = null;
    listUrl = null;
    detailUrl = null;

    constructor(options = {}) {

        this.gridId = options.gridId;
        this.listUrl = options.listUrl;
        this.detailUrl = options.detailUrl;
        this.sliderOptions = options.sliderOptions;
        this.userData = options.userData;

        if (BX.Main.gridManager) {
            this.grid = BX.Main.gridManager.getInstanceById(this.gridId);
        }

        BX.addCustomEvent('ModelProfileDetail:onDocumentSave', () => {
            this.grid?.reload();
        });
    }

    open(url) {
        BX.SidePanel.Instance.open(url, this.sliderOptions);
    }

    create() {
        BX.SidePanel.Instance.open(this.listUrl + "?ID=0", this.sliderOptions);
    }

    delete(id) {
        MessageBox.confirm(
            Loc.getMessage('BUSINESS_AI_HELPER_MODEL_TITLE_DELETE_CONTENT'),
            (messageBox, button) => {
                button.setWaiting();

                ajax.runAction(
                    'bestrank:businessaihelper.ModelProfile.delete',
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
            Loc.getMessage('BUSINESS_AI_HELPER_MODEL_BUTTON_CONFIRM'),
            (messageBox) => messageBox.close(),
            Loc.getMessage('BUSINESS_AI_HELPER_MODEL_BUTTON_BACK'),
        );
    }

    deleteList() {
        const ids = this.grid.getRows().getSelectedIds();
        if (ids && ids.length > 0) {
            ajax.runAction(
                'bestrank:businessaihelper.ModelProfile.deleteList',
                {
                    data: {
                        ids: ids,
                    }
                }
            ).then((response) => {
                this.grid?.reload();
            }).catch((response) => {
                if (response.errors) {
                    response.errors.forEach((error) => {
                        if (error.message) {
                            BX.UI.Notification.Center.notify({
                                content: BX.util.htmlspecialchars(error.message),
                            });
                        }
                    });
                }
                this.grid?.reload();
            });
        }
    }


    markFieldAsChangedByLabel(labelText) {
        const labels = document.querySelectorAll('.b24-form-control-label');
        for (let label of labels) {

            const cleanLabelText = label.textContent.trim().replace(/\s+/g, ' ');
            const cleanSearchText = labelText.trim().replace(/\s+/g, ' ');
            if (cleanLabelText.includes(cleanSearchText)) {
                const fieldContainer = label.closest('.b24-form-field');
                if (fieldContainer) {
                    const inputElement = fieldContainer.querySelector('input, textarea, select');
                    if (inputElement) {
                        const inputEvent = new Event('input', {bubbles: true});
                        inputElement.dispatchEvent(inputEvent);
                    }
                }
            }
        }

        return null;
    }

    getFormFieldMapping(formId) {
        return BX.ajax.runComponentAction('bestrank:businessaihelper.modelprofile.list', 'getFields', {
            mode: 'class',
        })
    }

    fillFormFields(fields, fieldMapping, userData) {
        fieldMapping?.forEach(mapping => {
            const field = fields.find(f => f.id === mapping.formFieldId);
            if (field && userData[mapping.value]) {
                const value = mapping.value === "PERSONAL_MOBILE"
                    ? (userData.PERSONAL_MOBILE || userData.WORK_PHONE)
                    : userData[mapping.value];

                if (value) {
                    field.value = value;
                    field.items[0].value = value;

                    setTimeout(() => {
                        this.markFieldAsChangedByLabel(field.label);
                    }, 100);
                }
            }
        });
    }

    tryFillForm(form, formId) {
        const fields = form?.pager?.pages?.[0]?.fields;
        form.setProperty("ourIdApp", 24);
        form.setProperty("host", window.location.host);
        this.getFormFieldMapping(formId).then(response => {
                const data = response.data;
                const fieldMapping = data[formId];
                if (fieldMapping != undefined) {
                    this.fillFormFields(fields, fieldMapping, this.userData);
                    form.pager.pages[0].fields = fields;
                }
            }
        );
    }

    addFormButtons() {
        let form = BX.create({
            tag: 'div',
            props: {className: 'ui-btn'},
            style: {
                padding: 0,
                color: '#525c69',
                'background-color':  '#075c7dff',
                'border-color': '#075c7dff'
            },
            children: [
                BX.create({
                    tag: 'script',
                    attrs: {
                        'data-b24-form': "click/456/dpjl12",
                        'data-skip-moving': "true"
                    },
                    html:
                        '(function(w,d,u){var s=d.createElement("script");s.async=true;s.src=u+"?"+(Date.now()/180000|0);var h=d.getElementsByTagName("script")[0];h.parentNode.insertBefore(s,h);})(window,document,"https://cdn-ru.bitrix24.ru/b398691/crm/form/loader_456.js");'
                })
            ]
        });

        BX.insertAfter(form, BX('b_br_business_ai_helper_model_profile_grid_filter_search_container'));

        form = BX.create({
            tag: 'div',
            props: {className: 'ui-btn'},
            style: {
                padding: 0,
                margin: '10px',
                color: '#525c69',
                'background-color':  '#3ab354',
                'border-color': '#3ab354'
            },
            children: [
                BX.create({
                    tag: 'script',
                    attrs: {
                        'data-b24-form': "click/450/3uushp",
                        'data-skip-moving': "true",
                    },
                    html:
                        '(function(w,d,u){var s=d.createElement("script");s.async=true;s.src=u+"?"+(Date.now()/180000|0);var h=d.getElementsByTagName("script")[0];h.parentNode.insertBefore(s,h);})(window,document,"https://cdn-ru.bitrix24.ru/b398691/crm/form/loader_450.js");'

                })
            ]
        });
        BX.insertAfter(form, BX('b_br_business_ai_helper_model_profile_grid_filter_search_container'));
    }
}

namespace.ModelProfileList = ModelProfileList;