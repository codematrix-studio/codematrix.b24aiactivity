import { Reflection} from 'main.core';
import { ControllersFactory } from './controller/controller-factory';

const namespace = Reflection.namespace('BX.BusinessAiHelper.Component');

class ModelProfileDetail
{
    static registerControllerFactory(entityEditorControllerFactory)
    {
        new ControllersFactory(entityEditorControllerFactory);
    }
}

namespace.ModelProfileDetail = ModelProfileDetail;