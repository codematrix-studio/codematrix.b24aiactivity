import { Reflection} from 'main.core';
import { ControllersFactory } from './controller/controller-factory';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

class PromptDetail
{
    static registerControllerFactory(entityEditorControllerFactory)
    {
        new ControllersFactory(entityEditorControllerFactory);
    }

    static crmMarkAsChanged(entityEditor) {

            const control = entityEditor.getControlById("default_column");

            if (!control)
                return;
            control.markAsChanged();
        }
    static changeTemperatureInput(item) {
        PromptDetail.applyNumericRestrictions(item);
    }

    static applyNumericRestrictions(item) {
        const control = item?.params?.control;
        const fieldId = control?._id;
        if (!fieldId || !(fieldId in restrictParams)) {
            return;
        }

        const max = restrictParams[fieldId].max;
        const min = restrictParams[fieldId].min;
        const input = control._input;
        if (!input) {
            return;
        }

        if (max !== undefined) {
            input.max = max;
        }
        if (min !== undefined) {
            input.min = min;
        }
        if (max !== undefined && input.value !== '' && Number(input.value) > max) {
            input.value = max;
        }
        if (min !== undefined && input.value !== '' && Number(input.value) < min) {
            input.value = min;
        }
        if (fieldId === 'SETTINGS___temperature') {
            input.step = 0.1;
        }
    }

    static getExamples(modelId) {
        if (BX('examples')) {
            BX.toggle(BX('examples'));
        } else {
            BX.ajax.runAction("bestrank:businessaihelper.Prompt.getExamples", {
                mode: "class",
                data: {modelId},
            }).then(function (response) {
                let templates = response.data;
                if (templates){
                    let childrens = [];
                    templates.forEach((template) => {
                        let children = BX.create('div', {

                            children: [
                                BX.create('div', {
                                    attrs: {
                                        className: 'ui-entity-editor-content-block',
                                    },
                                    style: {
                                        'margin-top': '20px'
                                    },
                                    children:
                                        [
                                            BX.create('div', {
                                                attrs: {
                                                    className: 'ui-entity-editor-header-title-text',
                                                },
                                                text: template.title
                                            }),
                                            BX.create('div', {
                                                attrs: {
                                                    className: 'ui-entity-editor-content-block-text',
                                                },
                                                text: template.prompt
                                            }),
                                            BX.create('textarea', {
                                                attrs: {
                                                    className: 'json-output ui-alert ui-alert-md',
                                                    id: template.name,
                                                },
                                                style: {
                                                    'margin-top': '10px',
                                                    'border': 'none',
                                                    'border-radius':'10px',
                                                    'overflow':'hidden',
                                                    'resize' :'none',
                                                    'height': '450px',
                                                    'width': '450px',

                                                },
                                                text: template.example_schema
                                            }),
                                            BX.create('button', {
                                                attrs: {
                                                    className: 'ui-btn ui-btn-secondary',
                                                },
                                                events: {click: function(){
                                                        let copyTextarea = document.getElementById(template.name);
                                                        copyTextarea.focus();
                                                        copyTextarea.select();
                                                        document.execCommand('copy');
                                                        copyTextarea.blur();
                                                    }
                                                },
                                                text: BX.message('BR_BAH_PROMPT_EXAMPLE_COPY') || 'Copy'
                                            }),
                                        ],
                                })
                            ]
                        });
                        childrens.push(children);

                    })
                    BX.insertAfter(BX.create('div', {
                        attrs: {
                            id: 'examples',
                        },

                        children: childrens
                    }), BX("exampleButt"));
                }
            });

        }
    }
    }

if(typeof BX.Crm.PromptUsesTabManager === "undefined")
{
    BX.Crm.PromptUsesTabManager = function()
    {
        this._id = "";
        this._container = null;
        this._items = null;
        this._menuManager = null;
    };
    BX.Crm.PromptUsesTabManager.prototype =
        {
            initialize: function(id, settings)
            {
                this._id = BX.type.isNotEmptyString(id) ? id : BX.util.getRandomString(4);
                settings = settings ? settings : {};

                this._container = BX.prop.getElementNode(settings, "container");

                var tabsById = {};
                BX.prop.getArray(settings, "data").forEach(function(itemData) {
                    if (!tabsById[itemData['id']])
                    {
                        tabsById[itemData['id']] = itemData;
                    }
                }.bind(this));

                this._menuManager = BX.Main.interfaceButtonsManager.getById(
                    BX.prop.getString(settings, "menuId")
                );
                var firstItem = null;
                this._items = [];
                this._menuManager.getAllItems().forEach(function(item) {
                    if (firstItem === null)
                    {
                        firstItem = item;
                    }

                    var itemData = tabsById[item.dataset.id];
                    if (!itemData)
                    {
                        return;
                    }

                    this._items.push(BX.Crm.PromptUsesTab.create(
                        itemData['id'],
                        {
                            manager: this,
                            data: itemData,
                            container: this._container.querySelector('[data-tab-id="' + itemData['id'] + '"]'),
                            menuContainer: item
                        }
                    ))
                }.bind(this));

                var activeItem = this._menuManager.getActive();
                if (activeItem['DATA_ID'] === 'main' && firstItem.dataset.id !== activeItem['DATA_ID'])
                {
                    const firstItemData = this._menuManager.getItemData(firstItem);
                    const script = firstItemData['ON_CLICK'];
                    if (BX.type.isNotEmptyString(script))
                    {
                        const match = script.match(/^BX\.onCustomEvent\('([A-Za-z0-9_:.-]+)'\);$/);
                        if (match)
                        {
                            BX.onCustomEvent(match[1]);
                        }
                    }
                }
            },
            getId: function()
            {
                return this._id;
            },
            findItemById: function(id)
            {
                for(var i = 0, length = this._items.length; i < length; i++)
                {
                    var currentItem = this._items[i];
                    if(currentItem.getId() === id)
                    {
                        return currentItem;
                    }
                }
                return null;
            },
            selectItem: function(item)
            {
                for(var i = 0, length = this._items.length; i < length; i++)
                {
                    var currentItem = this._items[i];
                    currentItem.setActive(currentItem === item);
                }
            },
            processItemSelect: function(item)
            {
                this.selectItem(item);
            },
            isVisibleItemMenu: function(item)
            {
                const itemMenuContainer = item.getMenuContainer();
                if (itemMenuContainer)
                {
                    return !this._menuManager.isDisabled(itemMenuContainer)
                        && this._menuManager.isVisibleItem(itemMenuContainer);
                }
                return false;
            },
            getTabMenuContainer: function()
            {
                return this._menuManager.itemsContainer;
            },
            getMoreButton: function()
            {
                return this._menuManager.getMoreButton();
            },
            getMoreMenu: function()
            {
                const moreMenu = this._menuManager.getMoreMenu();

                return moreMenu ? moreMenu : null;
            }
        };
    BX.Crm.PromptUsesTabManager.items = {};
    BX.Crm.PromptUsesTabManager.create = function(id, settings)
    {
        var self = new BX.Crm.PromptUsesTabManager();
        self.initialize(id, settings);
        this.items[self.getId()] = self;
        return self;
    }
}
//endregion

//region TAB
if(typeof BX.Crm.PromptUsesTab === "undefined")
{
    BX.Crm.PromptUsesTab = function()
    {
        this._id = "";
        this._data = {};
        this._manager = null;
        this._container = null;
        this._menuContainer = null;
        this.onMenuClick = this.onMenuClick.bind(this);

        this._isActive = false;
        this._isEnabled = false;
        this._loader = null;
    };
    BX.Crm.PromptUsesTab.prototype =
        {
            initialize: function(id, settings)
            {
                this._id = BX.type.isNotEmptyString(id) ? id : BX.util.getRandomString(4);

                settings = settings ? settings : {};
                this._data = BX.prop.getObject(settings, "data", {});
                this._manager = BX.prop.get(settings, "manager", null);
                this._container = BX.prop.getElementNode(settings, "container");
                this._menuContainer = BX.prop.getElementNode(settings, "menuContainer");

                this._isActive = BX.prop.getBoolean(this._data, "active", false);
                this._isEnabled = BX.prop.getBoolean(this._data, "enabled", true);

                BX.addCustomEvent(this._manager.getId() + '_click_' + this._id, this.onMenuClick);

                var loaderSettings = BX.prop.getObject(this._data, "loader", null);
                if(loaderSettings)
                {
                    loaderSettings["tabId"] = this._id;
                    loaderSettings["container"] = this._container;
                    this._loader = BX.Crm.EditorTabLazyLoader.create(
                        this._id,
                        loaderSettings
                    );
                }
            },
            getId: function()
            {
                return this._id;
            },
            getMenuContainer: function()
            {
                return this._menuContainer;
            },
            isEnabled: function()
            {
                return this._isEnabled;
            },
            isActive: function()
            {
                return this._isActive;
            },
            setActive: function(active)
            {
                active = !!active;
                if(this._isActive === active)
                {
                    return;
                }

                this._isActive = active;

                if(this._isActive)
                {
                    if(this._loader && !this._loader.isLoaded())
                    {
                        this._loader.load();
                    }
                    // setTimeout(BX.delegate(this.showTab, this), 10);
                    this.showTab()
                }
                else
                {
                    // setTimeout(BX.delegate(this.hideTab, this),220);
                    this.hideTab()
                }
            },
            showTab: function ()
            {
                BX.addClass(this._container, "crm-entity-section-tab-content-show");
                BX.removeClass(this._container, "crm-entity-section-tab-content-hide");
                BX.addClass(this._menuContainer, "main-buttons-item-active");

                this._container.style.display = "";
                this._container.style.position = "absolute";
                this._container.style.top = 0;
                this._container.style.left = 0;
                this._container.style.width = "100%";

                var showTab = new BX.easing({
                    duration : 350,
                    start : { opacity: 0, translateX:100 },
                    finish: { opacity: 100, translateX:0 },
                    transition : BX.easing.makeEaseOut(BX.easing.transitions.quart),
                    step: BX.delegate(
                        function(state)
                        {
                            this._container.style.opacity = state.opacity / 100;
                            this._container.style.transform = "translateX(" + state.translateX + "%)";
                        },
                        this
                    ),
                    complete: BX.delegate(
                        function()
                        {
                            BX.removeClass(this._container, "crm-entity-section-tab-content-show");
                            this._container.style.cssText = "";

                            BX.onCustomEvent(window, "onPromptUsessTabShow", [ this ]);
                        },
                        this
                    )
                });

                showTab.animate();

            },
            hideTab: function ()
            {
                BX.addClass(this._container, "crm-entity-section-tab-content-hide");
                BX.removeClass(this._container, "crm-entity-section-tab-content-show");
                BX.removeClass(this._menuContainer, "main-buttons-item-active");

                var hideTab = new BX.easing({
                    duration : 350,
                    start : { opacity: 100 },
                    finish: { opacity: 0 },
                    transition : BX.easing.makeEaseOut(BX.easing.transitions.quart),
                    step: BX.delegate(function(state) { this._container.style.opacity = state.opacity / 100; }, this),
                    complete: BX.delegate(
                        function ()
                        {
                            this._container.style.display = "none";
                            this._container.style.transform = "translateX(100%)";
                            this._container.style.opacity = 0;
                        },
                        this
                    )
                });

                hideTab.animate();

            },
            onMenuClick: function()
            {
                if (!this._isEnabled)
                {
                    return;
                }
                if(this._loader && !this._loader.isLoaded())
                {
                    this._loader.load();
                }
                this._manager.processItemSelect(this);
            }
        };
    BX.Crm.PromptUsesTab.create = function(id, settings)
    {
        var self = new BX.Crm.PromptUsesTab();
        self.initialize(id, settings);
        return self;
    }
}
//endregion

//region TAB LOADER
if(typeof(BX.Crm.EditorTabLazyLoader) === "undefined")
{
    BX.Crm.EditorTabLazyLoader = function()
    {
        this._id = "";
        this._settings = {};
        this._container = null;
        this._serviceUrl = "";
        this._tabId = "";
        this._params = {};

        this._isRequestRunning = false;
        this._isLoaded = false;
    };

    BX.Crm.EditorTabLazyLoader.prototype =
        {
            initialize: function(id, settings)
            {
                this._id = BX.type.isNotEmptyString(id) ? id : "crm_lf_disp_" + Math.random().toString().substring(2);
                this._settings = settings ? settings : {};

                this._container = BX(BX.prop.get(this._settings, "container", ""));
                if(!this._container)
                {
                    throw "Error: Could not find container.";
                }

                this._tabId = BX.prop.getString(this._settings, "tabId", "");
                if(this._tabId === "")
                {
                    throw "Error: Could not find tab id.";
                }

                this._params = BX.prop.getObject(this._settings, "componentData", {});

                this._ajaxComponentActionParams = BX.prop.getObject(this._params, "ajaxComponentActionParams", {});
                this._useAjaxComponentAction = BX.type.isNotEmptyObject(this._ajaxComponentActionParams);

                if (this._useAjaxComponentAction)
                {
                    this._componentName = BX.prop.getString(this._ajaxComponentActionParams, "componentName", "");
                    if(this._componentName === "")
                    {
                        throw "Error. Could not find component name.";
                    }

                    this._actionName = BX.prop.getString(this._ajaxComponentActionParams, "actionName", "");
                    if(this._actionName === "")
                    {
                        throw "Error. Could not find action name.";
                    }

                    this._signedParameters = BX.prop.getString(this._ajaxComponentActionParams, "signedParameters", "");
                    if(this._signedParameters === "")
                    {
                        throw "Error. Could not find signed parameters.";
                    }

                    this._template = BX.prop.getString(this._params, "template", "");
                    if(this._template === "")
                    {
                        throw "Error. Could not find template.";
                    }
                }
                else
                {
                    this._serviceUrl = BX.prop.getString(this._settings, "serviceUrl", "");
                    if(this._serviceUrl === "")
                    {
                        throw "Error. Could not find service url.";
                    }
                }
            },
            getId: function()
            {
                return this._id;
            },
            isLoaded: function()
            {
                return this._isLoaded;
            },
            load: function()
            {
                if(this._isLoaded)
                {
                    return;
                }

                var params = this._params;
                params["TAB_ID"] = this._tabId;
                this._startRequest(params);
            },
            _startRequest: function(request)
            {
                if(this._isRequestRunning)
                {
                    return false;
                }

                this._isRequestRunning = true;

                if (this._useAjaxComponentAction)
                {
                    BX.ajax.runComponentAction(this._componentName, this._actionName, {
                        signedParameters: this._signedParameters,
                        data: {
                            template: this._template
                        }
                    }).then(this._onRequestSuccess.bind(this), this._onRequestFailure.bind(this));
                }
                else
                {
                    BX.ajax({
                        url: this._serviceUrl,
                        method: "POST",
                        dataType: "html",
                        data:
                            {
                                "LOADER_ID": this._id,
                                "PARAMS": request
                            },
                        onsuccess: BX.delegate(this._onRequestSuccess, this),
                        onfailure: BX.delegate(this._onRequestFailure, this)
                    });
                }

                return true;
            },
            _onRequestSuccess: function(data)
            {
                this._isRequestRunning = false;
                if (this._useAjaxComponentAction)
                {
                    data = BX.prop.getObject(data, "data", {});
                    data = BX.prop.getString(data, "html", null);
                }

                BX.html(this._container, data);
                this._isLoaded = true;
            },
            _onRequestFailure: function(data)
            {
                this._isRequestRunning = false;
                this._isLoaded = true;
            }
        };

    BX.Crm.EditorTabLazyLoader.items = {};
    BX.Crm.EditorTabLazyLoader.create = function(id, settings)
    {
        var self = new BX.Crm.EditorTabLazyLoader();
        self.initialize(id, settings);
        this.items[self.getId()] = self;
        return self;
    };
}
//endregion
namespace.PromptDetail = PromptDetail;