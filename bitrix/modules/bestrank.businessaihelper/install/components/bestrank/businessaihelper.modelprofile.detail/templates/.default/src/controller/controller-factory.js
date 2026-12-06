import {type BaseEvent, EventEmitter} from 'main.core.events';
import {ModelProfileDetailController} from "./controller";

export class ControllersFactory
{
	constructor(eventName)
	{
		EventEmitter.subscribe(eventName + ':onInitialize', (event: BaseEvent) => {
			const [, eventArgs] = event.getCompatData();
			eventArgs.methods['model_profile'] = this.factory.bind(this);
		});

		const factory = BX.UI.EntityEditorControllerFactory;
		if (factory && factory.methods !== null)
		{
			factory.registerEventFactory('model_profile', this.factory.bind(this));
		}
	}

	factory(type, controlId, settings)
	{
		if (type === 'model_profile')
		{
			return new ModelProfileDetailController(controlId, settings);
		}

		return null;
	}
}
