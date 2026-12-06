import {type BaseEvent, EventEmitter} from 'main.core.events';
import {PromptDetailController} from "./controller";

export class ControllersFactory
{
	constructor(eventName)
	{
		EventEmitter.subscribe(eventName + ':onInitialize', (event: BaseEvent) => {
			const [, eventArgs] = event.getCompatData();
			eventArgs.methods['prompt'] = this.factory.bind(this);
		});

		const factory = BX.UI.EntityEditorControllerFactory;
		if (factory && factory.methods !== null)
		{
			factory.registerEventFactory('prompt', this.factory.bind(this));
		}
	}

	factory(type, controlId, settings)
	{
		if (type === 'prompt')
		{
			return new PromptDetailController(controlId, settings);
		}

		return null;
	}
}
