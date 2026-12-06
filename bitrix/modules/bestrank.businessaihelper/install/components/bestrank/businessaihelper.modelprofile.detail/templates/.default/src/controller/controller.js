export class ModelProfileDetailController extends BX.UI.EntityEditorController
{
	constructor(id, settings)
	{
		super();
		this.onControlChangedHandler = this.onControlChanged.bind(this);
		this.onListItemSelectHandler = this.onListItemSelect.bind(this);
		this.onSliderCloseHandler = this.onSliderClose.bind(this);
		this._modelItemsRequestId = 0;
		this._loadingApiProtocol = '';
		this._loadingProvider = '';
		this._currentProvider = '';
		this._closeConfirmOpened = false;
		this._allowSliderClose = false;
		this.initialize(id, settings);
	}

	doInitialize()
	{
		this._currentProvider = this.getProviderValue();

		if (this._editor)
		{
			BX.addCustomEvent(this._editor, 'onControlChanged', this.onControlChangedHandler);
			this._editor._enableCloseConfirmation = false;
		}
		BX.addCustomEvent(window, 'BX.UI.EntityEditorList:onItemSelect', this.onListItemSelectHandler);
		BX.addCustomEvent('SidePanel.Slider:onClose', this.onSliderCloseHandler);

		// After soft-reload with ?PROVIDER=... keep Save until user confirms.
		// Field.markAsChanged() is ignored in view mode; controller flag works always.
		const uri = new BX.Uri(window.location.href);
		if (uri.getQueryParam('PROVIDER'))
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
		if (!uri.getQueryParam('PROVIDER'))
		{
			return;
		}

		// Drop preview and restore values from DB.
		this.reloadModelProfileForm('');
	}

	release()
	{
		if (this._editor)
		{
			BX.removeCustomEvent(this._editor, 'onControlChanged', this.onControlChangedHandler);
		}
		BX.removeCustomEvent(window, 'BX.UI.EntityEditorList:onItemSelect', this.onListItemSelectHandler);
		BX.removeCustomEvent('SidePanel.Slider:onClose', this.onSliderCloseHandler);
	}

	onSliderClose(event)
	{
		if (!this._editor)
		{
			return;
		}

		const sidePanel = (window.top && window.top.BX && window.top.BX.SidePanel)
			? window.top.BX.SidePanel.Instance
			: BX.SidePanel.Instance;
		const slider = sidePanel.getSliderByWindow(window);
		if (!slider || slider !== event.getSlider() || !slider.isOpen())
		{
			return;
		}
		if (this._allowSliderClose)
		{
			return;
		}

		const hasChanges = (
			(typeof this._editor.hasChangedControls === 'function' && this._editor.hasChangedControls())
			|| (typeof this._editor.hasChangedControllers === 'function' && this._editor.hasChangedControllers())
		);
		if (!hasChanges)
		{
			return;
		}

		event.denyAction();

		if (this._closeConfirmOpened)
		{
			return;
		}

		this._closeConfirmOpened = true;
		const MessageBox = BX.UI?.Dialogs?.MessageBox;
		if (!MessageBox || typeof MessageBox.create !== 'function')
		{
			this._closeConfirmOpened = false;
			this._allowSliderClose = true;
			this._editor._enableCloseConfirmation = false;
			slider.close();

			return;
		}

		const closeConfirmation = MessageBox.create({
			message: BX.message('UI_ENTITY_EDITOR_CLOSE_CONFIRMATION'),
			title: BX.message('UI_ENTITY_EDITOR_CONFIRMATION'),
			okCaption: BX.message('JS_CORE_WINDOW_CLOSE'),
			cancelCaption: BX.message('JS_CORE_WINDOW_CANCEL'),
			buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
			onOk: () => {
				this._closeConfirmOpened = false;
				this._allowSliderClose = true;
				this._editor._enableCloseConfirmation = false;
				window.setTimeout(() => {
					slider.close();
				}, 0);

				return true;
			},
			onCancel: () => {
				this._closeConfirmOpened = false;

				return true;
			},
			popupOptions: {
				events: {
					onPopupClose: () => {
						this._closeConfirmOpened = false;
					},
				},
			},
		});
		closeConfirmation.show();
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

	getProviderValue()
	{
		const providerControl = this._editor ? this._editor.getControlById('PROVIDER') : null;
		const runtimeProvider = this.getControlRuntimeValue(providerControl);
		if (runtimeProvider)
		{
			return runtimeProvider;
		}

		return this._model ? String(this._model.getField('PROVIDER', '') || '') : '';
	}

	onControlChanged(control)
	{
		if (!control)
		{
			return;
		}

		const name = control.getName();
		if (name === 'PROVIDER')
		{
			this.handleProviderChange(this.getControlRuntimeValue(control));
			return;
		}

		if (name === 'API_PROTOCOL')
		{
			this.reloadModelItems(this.getControlRuntimeValue(control));
		}
	}

	onListItemSelect(control, eventArgs)
	{
		if (!control || control.getEditor() !== this._editor)
		{
			return;
		}

		const name = control.getName();
		const item = eventArgs ? eventArgs.item : null;
		const selectedValue = item ? String(item.value || '') : this.getControlRuntimeValue(control);

		if (name === 'PROVIDER')
		{
            // Prevent markAsChanged / form save; provider preview via URL reload.
			if (eventArgs)
			{
				eventArgs.cancel = true;
			}
			this.handleProviderChange(selectedValue);
			return;
		}

		if (name === 'API_PROTOCOL')
		{
			this.reloadModelItems(selectedValue);
		}
	}

	handleProviderChange(provider)
	{
		provider = String(provider || '');
		if (!provider || provider === this._currentProvider || provider === this._loadingProvider)
		{
			return;
		}

		this.reloadModelProfileForm(provider);
	}

	reloadModelProfileForm(provider)
	{
		provider = String(provider || '');
		const sidePanel = (window.top && window.top.BX && window.top.BX.SidePanel)
			? window.top.BX.SidePanel.Instance
			: BX.SidePanel.Instance;
		const slider = sidePanel.getSliderByWindow(window) || sidePanel.getTopSlider();

		this._loadingProvider = provider;
		this._loadingApiProtocol = '';
		this._modelItemsRequestId += 1;

		const prepareSliderForSoftReload = () => {
			if (!slider || !slider.getData)
			{
				return;
			}

			const data = slider.getData();
			// Wrapper CLOSE_AFTER_SAVE persists these flags across reload and closes the slider.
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

		this._loadingProvider = '';
		if (provider)
		{
			this._currentProvider = provider;
		}

		const applyProviderParam = (uri) => {
			if (provider)
			{
				uri.setQueryParam('PROVIDER', provider);
			}
			else if (BX.type.isFunction(uri.removeQueryParam))
			{
				uri.removeQueryParam('PROVIDER');
			}
			else
			{
				uri.setQueryParam('PROVIDER', '');
			}
		};

		if (!slider)
		{
			const uri = new BX.Uri(window.location.href);
			applyProviderParam(uri);
			window.location.href = uri.toString();
			return;
		}

		const sliderUri = new BX.Uri(slider.getUrl());
		applyProviderParam(sliderUri);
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
		applyProviderParam(frameUri);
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

	reloadModelItems(apiProtocol)
	{
		apiProtocol = String(apiProtocol || '');
		const provider = this.getProviderValue();
		const id = this._model ? parseInt(this._model.getField('ID', 0), 10) : 0;

		if (!provider || !apiProtocol)
		{
			return;
		}

		if (apiProtocol === this._loadingApiProtocol)
		{
			return;
		}

		this._loadingApiProtocol = apiProtocol;
		const requestId = ++this._modelItemsRequestId;

		BX.ajax.runComponentAction('bestrank:businessaihelper.modelprofile.detail', 'getModelItems', {
			mode: 'class',
			data: {
				provider,
				apiProtocol,
				id: Number.isNaN(id) ? 0 : id,
			},
		}).then((response) => {
			if (requestId !== this._modelItemsRequestId)
			{
				return;
			}

			this._loadingApiProtocol = '';
			const items = response?.data?.items || [];
			this.applyModelItems(items);
		}).catch(() => {
			if (requestId === this._modelItemsRequestId)
			{
				this._loadingApiProtocol = '';
			}
		});
	}

	applyModelItems(items)
	{
		const modelControl = this._editor ? this._editor.getControlById('MODEL') : null;
		if (!modelControl || typeof modelControl.setItems !== 'function')
		{
			return;
		}

		modelControl.setItems(items);

		const schemeElement = typeof modelControl.getSchemeElement === 'function'
			? modelControl.getSchemeElement()
			: modelControl._schemeElement;
		if (schemeElement && typeof schemeElement.setDataParam === 'function')
		{
			schemeElement.setDataParam('items', items);
		}

		const currentValue = this._model
			? String(this._model.getField('MODEL', '') || '')
			: String(modelControl._selectedValue || modelControl.getValue() || '');
		const values = items.map((item) => String(item.VALUE || ''));
		const keepCurrent = currentValue !== '' && values.includes(currentValue);
		const firstItem = items.length > 0 ? items[0] : null;
		const value = keepCurrent ? currentValue : (firstItem ? String(firstItem.VALUE || '') : '');

		if (this._model)
		{
			this._model.setField('MODEL', value, { originator: modelControl });
		}

		if (typeof modelControl.setValue === 'function')
		{
			modelControl.setValue(value);
		}
		else
		{
		modelControl._selectedValue = value;
		if (modelControl._input)
		{
			modelControl._input.value = value;
		}
		}

		modelControl.refreshLayout();
		modelControl.markAsChanged();
		this.markAsChanged();
	}

	onAfterSave()
	{
		super.onAfterSave();
		window.top.BX.onCustomEvent('ModelProfileDetail:onDocumentSave');
		let sliders = BX.SidePanel.Instance.getOpenSliders();
		sliders.forEach((slider) => {
			slider.getWindow().BX.onCustomEvent('ModelProfileDetail:onDocumentSave');
		});
	}
}