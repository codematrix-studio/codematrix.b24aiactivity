export class PromptDetailController extends BX.UI.EntityEditorController
{
	constructor(id, settings)
	{
		super();
		this.onControlChangedHandler = this.onControlChanged.bind(this);
		this.onListItemSelectHandler = this.onListItemSelect.bind(this);
		this._modelMetaRequestId = 0;
		this._loadingModelId = 0;
		this._provider = '';
		this._llmModelId = 0;
		this.initialize(id, settings);
	}

	doInitialize()
	{
		const config = typeof this.getConfig === 'function' ? this.getConfig() : (this._config || {});
		this._provider = String(config.provider || '');
		this._llmModelId = parseInt(config.modelId || this.getModelIdValue() || 0, 10) || 0;

		if (this._editor)
		{
			BX.addCustomEvent(this._editor, 'onControlChanged', this.onControlChangedHandler);
		}
		BX.addCustomEvent(window, 'BX.UI.EntityEditorList:onItemSelect', this.onListItemSelectHandler);

		// After soft-reload with ?MODEL_ID=... keep Save until user confirms.
		const uri = new BX.Uri(window.location.href);
		if (uri.getQueryParam('MODEL_ID'))
		{
			window.setTimeout(() => {
				this.markAsChanged();
				if (this._editor && typeof this._editor.showToolPanel === 'function')
				{
					this._editor.showToolPanel();
				}
		}, 0);
	}
	}

	innerCancel()
	{
		const uri = new BX.Uri(window.location.href);
		if (!uri.getQueryParam('MODEL_ID'))
		{
			return;
		}

		this.reloadPromptForm(0);
	}

	release()
	{
		if (this._editor)
		{
			BX.removeCustomEvent(this._editor, 'onControlChanged', this.onControlChangedHandler);
		}
		BX.removeCustomEvent(window, 'BX.UI.EntityEditorList:onItemSelect', this.onListItemSelectHandler);
	}

	getControlRuntimeValue(control)
	{
		if (!control)
		{
			return '';
		}

		if (typeof control.getRuntimeValue === 'function')
		{
			const runtimeValue = control.getRuntimeValue();
			if (runtimeValue !== '' && runtimeValue !== null && runtimeValue !== undefined)
			{
				return String(runtimeValue);
			}
		}

		return String(control.getValue() || '');
	}

	getModelIdValue()
	{
		const control = this._editor ? this._editor.getControlById('MODEL_ID') : null;
		const runtimeValue = this.getControlRuntimeValue(control);
		if (runtimeValue)
		{
			return parseInt(runtimeValue, 10) || 0;
		}

		return this._model ? (parseInt(this._model.getField('MODEL_ID', 0), 10) || 0) : 0;
	}

	onControlChanged(control)
	{
		if (!control || control.getName() !== 'MODEL_ID')
		{
			return;
		}

		this.handleModelIdChange(parseInt(this.getControlRuntimeValue(control), 10) || 0);
	}

	onListItemSelect(control, eventArgs)
	{
		if (!control || control.getEditor() !== this._editor || control.getName() !== 'MODEL_ID')
		{
			return;
		}

		// Prevent markAsChanged / form save; model preview via URL reload / AJAX meta.
		if (eventArgs)
		{
			eventArgs.cancel = true;
		}

		const item = eventArgs ? eventArgs.item : null;
		const modelId = parseInt(item ? item.value : this.getControlRuntimeValue(control), 10) || 0;
		this.handleModelIdChange(modelId);
	}

	handleModelIdChange(modelId)
	{
		modelId = parseInt(modelId, 10) || 0;
		if (!modelId || modelId === this._llmModelId || modelId === this._loadingModelId)
		{
			return;
		}

		this._loadingModelId = modelId;
		const requestId = ++this._modelMetaRequestId;

		BX.ajax.runComponentAction('bestrank:businessaihelper.prompt.detail', 'getPromptMeta', {
			mode: 'class',
			data: {
				modelId,
				currentProvider: this._provider,
			},
		}).then((response) => {
			if (requestId !== this._modelMetaRequestId)
			{
				return;
			}

			const data = response?.data || {};
			if (data.needsFullReload || this._provider === '' || this.hasMissingVisibleFields(data.visibleFieldIds || []))
			{
				this.reloadPromptForm(modelId);
				return;
			}

			this._loadingModelId = 0;
			this._llmModelId = modelId;
			this._provider = String(data.provider || this._provider);
			this.applyModelIdValue(modelId);
			this.applyPromptMeta(data);
		}).catch(() => {
			if (requestId === this._modelMetaRequestId)
			{
				this.reloadPromptForm(modelId);
			}
		});
	}

	hasMissingVisibleFields(visibleFieldIds)
	{
		if (!this._editor || !Array.isArray(visibleFieldIds))
		{
			return false;
		}

		const skip = {
			TITLE: true,
			MODEL_ID: true,
			DESCRIPTION: true,
			ID: true,
		};

		return visibleFieldIds.some((fieldId) => {
			const id = String(fieldId || '');
			if (!id || skip[id])
			{
				return false;
			}

			return !this._editor.getControlById(id);
		});
	}

	applyModelIdValue(modelId)
	{
		modelId = parseInt(modelId, 10) || 0;
		const control = this._editor ? this._editor.getControlById('MODEL_ID') : null;
		const value = modelId > 0 ? String(modelId) : '';

		if (this._model)
		{
			this._model.setField('MODEL_ID', value, { originator: control });
		}

		if (!control)
		{
			return;
		}

		control._selectedValue = value;
		if (control._input)
		{
			control._input.value = value;
		}
		if (typeof control.refreshLayout === 'function')
		{
			control.refreshLayout();
		}
		if (typeof control.markAsChanged === 'function')
		{
			control.markAsChanged();
		}
	}

	applyPromptMeta(data)
	{
		const visibleIds = Array.isArray(data.visibleFieldIds) ? data.visibleFieldIds : [];
		const visibleMap = {};
		visibleIds.forEach((id) => {
			visibleMap[String(id)] = true;
		});

		const controls = this.collectEditorFields();
		controls.forEach((control) => {
			const name = control.getName ? String(control.getName()) : '';
			if (!name || name === 'MODEL_ID' || name === 'TITLE' || name === 'DESCRIPTION' || name === 'ID')
			{
				return;
			}

			if (typeof control.setVisible === 'function')
			{
				control.setVisible(!!visibleMap[name]);
			}
		});

		const listFields = data.listFields && typeof data.listFields === 'object' ? data.listFields : {};
		Object.keys(listFields).forEach((fieldId) => {
			const control = this._editor ? this._editor.getControlById(fieldId) : null;
			if (!control || typeof control.setItems !== 'function')
			{
				return;
			}

			const items = listFields[fieldId] || [];
			control.setItems(items);
			const schemeElement = typeof control.getSchemeElement === 'function'
				? control.getSchemeElement()
				: control._schemeElement;
			if (schemeElement && typeof schemeElement.setDataParam === 'function')
			{
				schemeElement.setDataParam('items', items);
			}

			const currentValue = this.getControlRuntimeValue(control);
			const hasCurrent = items.some((item) => String(item.VALUE) === String(currentValue));
			const nextValue = hasCurrent ? currentValue : (items[0] ? String(items[0].VALUE || '') : '');
			if (this._model)
			{
				this._model.setField(fieldId, nextValue, { originator: control });
			}
			control._selectedValue = nextValue;
			if (control._input)
			{
				control._input.value = nextValue;
			}
			control.refreshLayout();
		});

		if (typeof restrictParams !== 'undefined' && data.restrictions)
		{
			restrictParams = data.restrictions;
		}
	}

	collectEditorFields()
	{
		const result = [];
		if (!this._editor || typeof this._editor.getControls !== 'function')
		{
			return result;
		}

		const walk = (controls) => {
			(controls || []).forEach((control) => {
				if (!control)
				{
					return;
				}
				if (control.getChildren && control.getChildren())
				{
					walk(control.getChildren());
				}
				else if (control.getName)
				{
					result.push(control);
				}
			});
		};

		walk(this._editor.getControls());
		return result;
	}

	reloadPromptForm(modelId)
	{
		modelId = parseInt(modelId, 10) || 0;
		const sidePanel = (window.top && window.top.BX && window.top.BX.SidePanel)
			? window.top.BX.SidePanel.Instance
			: BX.SidePanel.Instance;
		const slider = sidePanel.getSliderByWindow(window) || sidePanel.getTopSlider();

		const prepareSliderForSoftReload = () => {
			if (!slider || !slider.getData)
			{
				return;
			}

			const data = slider.getData();
			if (BX.type.isFunction(data.delete))
			{
				data.delete('closeAfterSave');
				data.delete('reloadGridAfterSave');
			}
			else if (BX.type.isFunction(data.set))
			{
				data.set('closeAfterSave', false);
				data.set('reloadGridAfterSave', false);
			}
		};

		this._loadingModelId = 0;
		if (modelId > 0)
		{
			this._llmModelId = modelId;
		}

		const applyModelIdParam = (uri) => {
			if (modelId > 0)
			{
				uri.setQueryParam('MODEL_ID', String(modelId));
			}
			else if (BX.type.isFunction(uri.removeQueryParam))
			{
				uri.removeQueryParam('MODEL_ID');
			}
			else
			{
				uri.setQueryParam('MODEL_ID', '');
			}
		};

		if (!slider)
		{
			const uri = new BX.Uri(window.location.href);
			applyModelIdParam(uri);
			window.location.href = uri.toString();
			return;
		}

		const sliderUri = new BX.Uri(slider.getUrl());
		applyModelIdParam(sliderUri);
		const nextSliderUrl = sliderUri.toString();

		prepareSliderForSoftReload();

		if (BX.type.isFunction(slider.setUrl))
		{
			slider.setUrl(nextSliderUrl);
		}

		// slider.reload() only does location.reload() and ignores setUrl — navigate iframe explicitly.
		const frameWindow = BX.type.isFunction(slider.getFrameWindow)
			? slider.getFrameWindow()
			: window;
		const frameUri = new BX.Uri(
			frameWindow && frameWindow.location
				? frameWindow.location.href
				: window.location.href
		);
		applyModelIdParam(frameUri);
		if (!frameUri.getQueryParam('IFRAME'))
		{
			frameUri.setQueryParam('IFRAME', 'Y');
			frameUri.setQueryParam('IFRAME_TYPE', 'SIDE_SLIDER');
		}

		if (frameWindow && frameWindow.location)
		{
			frameWindow.location.href = frameUri.toString();
			return;
		}

		window.location.href = frameUri.toString();
	}

	onAfterSave()
	{
		super.onAfterSave();
		window.top.BX.onCustomEvent('PromptDetail:onDocumentSave');
		let sliders = BX.SidePanel.Instance.getOpenSliders();

		sliders.forEach((slider) => {
			slider.getWindow().BX.onCustomEvent('PromptDetail:onDocumentSave');
		});
	}
}