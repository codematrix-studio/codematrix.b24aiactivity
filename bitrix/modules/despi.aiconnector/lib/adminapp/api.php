<?php



namespace Despi\Aiconnector\AdminApp;

use Bitrix\Main\Engine\Controller;
use Bitrix\Main\Engine\ActionFilter\Authentication;
use Bitrix\Main\Engine\ActionFilter\Csrf;
use Bitrix\Main\Engine\ActionFilter\HttpMethod;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Error;
use Bitrix\Main\AccessDeniedException;

use Despi\Aiconnector\Core\Profiles\ProfileManager;

use Despi\Aiconnector\AdminApp\Actions\DashboardActions;
use Despi\Aiconnector\AdminApp\Actions\DataSourceActions;
use Despi\Aiconnector\AdminApp\Actions\ElementActions;
use Despi\Aiconnector\AdminApp\Actions\EnqueueActions;
use Despi\Aiconnector\AdminApp\Actions\EntityFieldActions;
use Despi\Aiconnector\AdminApp\Actions\EnumActions;
use Despi\Aiconnector\AdminApp\System\EventActions;
use Despi\Aiconnector\AdminApp\Actions\ImageSnapshotActions;
use Despi\Aiconnector\AdminApp\System\JournalActions;
use Despi\Aiconnector\AdminApp\System\LogActions;
use Despi\Aiconnector\AdminApp\Actions\PipelineActions;
use Despi\Aiconnector\AdminApp\Actions\PipelineApplyActions;
use Despi\Aiconnector\AdminApp\Actions\PromptActions;
use Despi\Aiconnector\AdminApp\Actions\PromptCollectionActions;
use Despi\Aiconnector\AdminApp\Actions\PromptImproverActions;
use Despi\Aiconnector\AdminApp\Actions\ProviderActions;
use Despi\Aiconnector\AdminApp\Actions\QueueAgentActions;
use Despi\Aiconnector\AdminApp\Actions\SectionActions;
use Despi\Aiconnector\AdminApp\System\SettingsActions;
use Despi\Aiconnector\AdminApp\Actions\StepAssistantActions;
use Despi\Aiconnector\AdminApp\Actions\StepImageActions;
use Despi\Aiconnector\AdminApp\Actions\StepPresetActions;
use Despi\Aiconnector\AdminApp\System\SystemActions;
use Despi\Aiconnector\AdminApp\Actions\ValidatorActions;

class Api extends Controller
{
	


	protected function getActionMap(): array
	{
		return array_merge(
			DashboardActions::ACTION_MAP,
			DataSourceActions::ACTION_MAP,
			ElementActions::ACTION_MAP,
			EnqueueActions::ACTION_MAP,
			EntityFieldActions::ACTION_MAP,
			EnumActions::ACTION_MAP,
			EventActions::ACTION_MAP,
			ImageSnapshotActions::ACTION_MAP,
			JournalActions::ACTION_MAP,
			LogActions::ACTION_MAP,
			PipelineActions::ACTION_MAP,
			PipelineApplyActions::ACTION_MAP,
			PromptActions::ACTION_MAP,
			PromptCollectionActions::ACTION_MAP,
			PromptImproverActions::ACTION_MAP,
			ProviderActions::ACTION_MAP,
			QueueAgentActions::ACTION_MAP,
			SectionActions::ACTION_MAP,
			SettingsActions::ACTION_MAP,
			StepAssistantActions::ACTION_MAP,
			StepImageActions::ACTION_MAP,
			StepPresetActions::ACTION_MAP,
			SystemActions::ACTION_MAP,
			ValidatorActions::ACTION_MAP,
		);
	}

	


	protected function getDefaultPreFilters()
	{

		return [
			new Authentication(),
			new HttpMethod([HttpMethod::METHOD_POST]),
			new Csrf()
		];
	}

	

	


	public function getMethodMappingAction(): ?array
	{
		$this->assertAdminAccess();
		try {
			return array_map(function ($config) {
				
				return $config['params'];
			}, $this->getActionMap());
		} catch (\Throwable $e) {
			$this->addErrorException($e);
		}

		return null;
	}


	

	

	public function rollbackPipelineWriteAction(int $profileId, int $id, string $rolledBackBy = 'operator'): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(DashboardActions::class, 'rollbackPipelineWrite', [$id, $rolledBackBy]);
	}

	public function getRunCostSummaryAction(int $profileId, string $pipelineRunId = ''): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(DashboardActions::class, 'getRunCostSummary', [$pipelineRunId]);
	}

	public function getEntityEditUrlTemplateAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(DashboardActions::class, 'getEntityEditUrlTemplate', []);
	}

	public function getDemoWriteUsageAction(): ?string
	{
		return $this->handleAction(DashboardActions::class, 'getDemoWriteUsage', []);
	}

	public function getDashboardSummaryAction(int $profileId, int $days = 30, int $withUsage = 1): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(DashboardActions::class, 'getDashboardSummary', [$days, (bool) $withUsage]);
	}


	

	public function getIblockListAction(): ?string
	{
		return $this->handleAction(DataSourceActions::class, 'getIblockList', []);
	}


	

	public function getFilteredElementsAction(int $profileId, int $limit = 20, int $offset = 0): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ElementActions::class, 'getFilteredElements', [$limit, $offset]);
	}

	public function getFilteredElementsWithStatusAction(
		int $profileId,
		int $limit = 20,
		int $offset = 0,
		string $queueStatus = '',
		string $search = '',
		int $sectionId = 0,
		int $withSubsections = 1,
		int $idsOnly = 0
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(ElementActions::class, 'getFilteredElementsWithStatus', [$limit, $offset, $queueStatus, $search, $sectionId, $withSubsections, $idsOnly]);
	}

	public function getSourceSectionsAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ElementActions::class, 'getSourceSections', []);
	}

	public function getEntityRunProgressAction(int $profileId, int $entityId = 0): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ElementActions::class, 'getEntityRunProgress', [$entityId]);
	}


	

	public function enqueueFilteredElementsAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'enqueueFilteredElements', []);
	}

	public function requeueElementAction(int $profileId, int $entityId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'requeueElement', [$entityId]);
	}

	


	public function requeueElementsBatchAction(int $profileId, array $entityIds): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'requeueElementsBatch', [$entityIds]);
	}

	public function dequeueAllElementsAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'dequeueAllElements', []);
	}

	public function dequeueElementAction(int $profileId, int $entityId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'dequeueElement', [$entityId]);
	}

	


	public function dequeueElementsBatchAction(int $profileId, array $entityIds): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(EnqueueActions::class, 'dequeueElementsBatch', [$entityIds]);
	}


	

	public function getEntityFieldsAction(string $entityType, int $entityId): ?string
	{
		return $this->handleAction(EntityFieldActions::class, 'getEntityFields', [$entityType, $entityId]);
	}

	public function getLinkedValuesAction(
		string $entityType,
		int $entityId,
		string $propertyId,
		int $limit = 10,
		int $offset = 0
	): ?string {
		return $this->handleAction(EntityFieldActions::class, 'getLinkedValues', [$entityType, $entityId, $propertyId, $limit, $offset]);
	}


	

	public function getEntityTypesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getEntityTypes', []);
	}

	public function getIblockFieldTypesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getIblockFieldTypes', []);
	}

	public function getProviderTypesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getProviderTypes', []);
	}

	public function getRetryStrategiesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getRetryStrategies', []);
	}

	public function getStepTypesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getStepTypes', []);
	}

	public function getTaskStatusesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getTaskStatuses', []);
	}

	public function getValidationFailActionsAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getValidationFailActions', []);
	}

	public function getWriteModesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getWriteModes', []);
	}

	public function getPostprocessorTypesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getPostprocessorTypes', []);
	}

	public function getEntityRunStatesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getEntityRunStates', []);
	}

	public function getStepRunStatusesAction(): ?string
	{
		return $this->handleAction(EnumActions::class, 'getStepRunStatuses', []);
	}


	

	public function getEventsListAction(): ?string
	{
		return $this->handleAction(EventActions::class, 'getEventsList', []);
	}

	public function toggleEventAction(string $moduleId, string $eventName, int $active): ?string
	{
		return $this->handleAction(EventActions::class, 'toggleEvent', [$moduleId, $eventName, (bool) $active]);
	}

	public function registerEventsAction(): ?string
	{
		return $this->handleAction(EventActions::class, 'registerEvents', []);
	}

	public function unregisterEventsAction(): ?string
	{
		return $this->handleAction(EventActions::class, 'unregisterEvents', []);
	}


	

	public function getImageSnapshotsAction(
		int $profileId,
		string $entityType,
		int $entityTypeId,
		int $entityId,
		string $targetField = ''
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(ImageSnapshotActions::class, 'getImageSnapshots', [$entityType, $entityTypeId, $entityId, $targetField]);
	}

	public function restoreImageSnapshotAction(int $profileId, int $id): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ImageSnapshotActions::class, 'restoreImageSnapshot', [$id]);
	}


	

	public function clearJournalAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(JournalActions::class, 'clearJournal', []);
	}


	

	public function getLogMessagesAction(int $profileId, string $file = ''): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(LogActions::class, 'getLogMessages', [$file]);
	}

	public function getLogFileListAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(LogActions::class, 'getLogFileList', []);
	}

	public function getLogFileContentAction(int $profileId, string $file = ''): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(LogActions::class, 'getLogFileContent', [$file]);
	}

	public function refreshLogFileAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(LogActions::class, 'refreshLogFile', []);
	}


	

	public function getPipelineConfigAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineActions::class, 'getPipelineConfig', []);
	}

	


	public function previewStepPromptAction(
		int $profileId,
		int $stepIndex,
		int $entityId,
		array $previousResults = []
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineActions::class, 'previewStepPrompt', [$stepIndex, $entityId, $previousResults]);
	}

	


	public function runStepAction(int $profileId, int $stepIndex, int $entityId, array $previousResults = []): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineActions::class, 'runStep', [$stepIndex, $entityId, $previousResults]);
	}

	public function pollStepTestAction(int $profileId, string $token): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineActions::class, 'pollStepTest', [$token]);
	}


	

	public function applyPipelineWriteAction(
		int $profileId,
		int $id,
		int $useOverride = 0,
		string $overrideValue = '',
		string $appliedBy = 'operator'
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'applyPipelineWrite', [$id, $useOverride, $overrideValue, $appliedBy]);
	}

	public function reapplyPipelineWriteAction(
		int $profileId,
		int $id,
		int $useOverride = 0,
		string $overrideValue = '',
		string $appliedBy = 'operator'
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'reapplyPipelineWrite', [$id, $useOverride, $overrideValue, $appliedBy]);
	}

	



	public function applyPipelineWritesBatchAction(
		int $profileId,
		array $ids,
		array $valuesOverride = [],
		string $appliedBy = 'operator'
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'applyPipelineWritesBatch', [$ids, $valuesOverride, $appliedBy]);
	}

	public function rejectPipelineWriteAction(
		int $profileId,
		int $id,
		string $reason = '',
		string $rejectedBy = 'operator'
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'rejectPipelineWrite', [$id, $reason, $rejectedBy]);
	}

	


	public function rejectPipelineWritesBatchAction(
		int $profileId,
		array $ids,
		string $reason = '',
		string $rejectedBy = 'operator'
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'rejectPipelineWritesBatch', [$ids, $reason, $rejectedBy]);
	}

	


	public function getPipelineWriteImagePreviewsAction(int $profileId, array $ids): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'getPipelineWriteImagePreviews', [$ids]);
	}

	


	public function getPipelineResultImagesAction(int $profileId, array $ids): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PipelineApplyActions::class, 'getPipelineResultImages', [$ids]);
	}


	

	public function getProfilePlaceholdersAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PromptActions::class, 'getProfilePlaceholders', []);
	}

	public function reconstructResultPromptsAction(int $profileId, int $pipelineResultId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PromptActions::class, 'reconstructResultPrompts', [$pipelineResultId]);
	}


	

	


	public function getPromptListAction(int $limit = 50, int $offset = 0, string $search = '', array $tags = []): ?string
	{
		return $this->handleAction(PromptCollectionActions::class, 'getPromptList', [$limit, $offset, $search, $tags]);
	}

	public function getAllPromptTagsAction(): ?string
	{
		return $this->handleAction(PromptCollectionActions::class, 'getAllPromptTags', []);
	}


	

	


	public function improvePromptAction(string $prompt, int $profileId, array $context = []): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PromptImproverActions::class, 'improvePrompt', [$prompt, $context]);
	}

	


	public function generatePromptAction(string $description, int $profileId, array $context = []): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(PromptImproverActions::class, 'generatePrompt', [$description, $context]);
	}


	

	public function testProviderConnectionAction(string $message, int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ProviderActions::class, 'testProviderConnection', [$message]);
	}

	public function getModelsAction(string $providerCode, int $profileId, string $purpose = 'text'): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(ProviderActions::class, 'getModels', [$providerCode, $purpose]);
	}


	

	public function installAgentAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'installAgent', []);
	}

	public function removeAgentAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'removeAgent', []);
	}

	public function getAgentStatusAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'getAgentStatus', []);
	}

	public function getQueueStatsFilteredAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'getQueueStatsFiltered', []);
	}

	public function triggerAgentAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'triggerAgent', []);
	}

	public function validatePipelineAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'validatePipeline', []);
	}

	public function ensureAgentAction(int $profileId, int $targetProfileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(QueueAgentActions::class, 'ensureAgent', [$targetProfileId]);
	}


	

	public function getSectionsAction(int $iblockId, int $sectionId = 0): ?string
	{
		return $this->handleAction(SectionActions::class, 'getSections', [$iblockId, $sectionId]);
	}

	public function getFilteredSectionsAction(int $profileId, int $limit = 20, int $offset = 0): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SectionActions::class, 'getFilteredSections', [$limit, $offset]);
	}


	

	


	public function saveSettingsBatchAction(array $settingsValues, int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SettingsActions::class, 'saveSettingsBatch', [$settingsValues]);
	}

	


	public function getSettingsBatchAction(array $codes, int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SettingsActions::class, 'getSettingsBatch', [$codes]);
	}

	public function clearSettingsAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SettingsActions::class, 'clearSettings', []);
	}

	public function copySettingsFromProfileAction(int $sourceProfileId, int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SettingsActions::class, 'copySettingsFromProfile', [$sourceProfileId]);
	}


	

	




	public function askStepAssistantAction(
		int $profileId,
		string $message,
		array $history = [],
		array $step = [],
		array $context = [],
		string $model = ''
	): ?string {
		$this->setProfileId($profileId);
		return $this->handleAction(StepAssistantActions::class, 'askStepAssistant', [$message, $history, $step, $context, $model]);
	}


	

	public function uploadStepImageAction(int $profileId, int $stepOrder, string $content): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(StepImageActions::class, 'uploadStepImage', [$stepOrder, $content]);
	}

	


	public function getStepImagesAction(int $profileId, array $fileIds = []): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(StepImageActions::class, 'getStepImages', [$fileIds]);
	}

	public function deleteStepImageAction(int $profileId, int $fileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(StepImageActions::class, 'deleteStepImage', [$fileId]);
	}


	

	public function getStepPresetsAction(): ?string
	{
		return $this->handleAction(StepPresetActions::class, 'getStepPresets', []);
	}

	


	public function saveStepPresetAction(string $name = '', string $description = '', array $step = []): ?string
	{
		return $this->handleAction(StepPresetActions::class, 'saveStepPreset', [$name, $description, $step]);
	}

	public function deleteStepPresetAction(int $id = 0): ?string
	{
		return $this->handleAction(StepPresetActions::class, 'deleteStepPreset', [$id]);
	}


	

	public function getLicenseDataAction(string $nonce): ?string
	{
		return $this->handleAction(SystemActions::class, 'getLicenseData', [$nonce]);
	}

	public function getDemoStateAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'getDemoState', []);
	}

	public function getModuleInfoAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'getModuleInfo', []);
	}

	public function installDbAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'installDb', []);
	}

	public function reinstallDbAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'reinstallDb', []);
	}

	public function uninstallDbAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'uninstallDb', []);
	}

	public function initializeModuleAction(): ?string
	{
		return $this->handleAction(SystemActions::class, 'initializeModule', []);
	}

	public function getOrmTablesStatsAction(int $profileId): ?string
	{
		$this->setProfileId($profileId);
		return $this->handleAction(SystemActions::class, 'getOrmTablesStats', []);
	}


	

	public function getValidatorSchemasAction(): ?string
	{
		return $this->handleAction(ValidatorActions::class, 'getValidatorSchemas', []);
	}

	


	public function validateContentAction(string $content, array $validators): ?string
	{
		return $this->handleAction(ValidatorActions::class, 'validateContent', [$content, $validators]);
	}

	

	private function assertAdminAccess(): void
	{

		global $USER;
		if (!($USER instanceof \CUser) || !$USER->IsAdmin()) {
			throw new AccessDeniedException('Access denied');
		}
	}

	protected function setProfileId(int $profileId): void
	{
		$this->assertAdminAccess();
		ProfileManager::getInstance()->setProfileId($profileId);
	}

	


	protected function handleAction(string $serviceClass, string $method, array $params = []): ?string
	{
		$this->assertAdminAccess();
		try {
			$service = new $serviceClass();
			
			$callable = [$service, $method];
			$result = call_user_func_array($callable, $params);
			return $this->returnJson($result);
		} catch (\Throwable $e) {
			$this->addErrorException($e);
			return $this->returnJson(['success' => false]);
		}
	}

	protected function addErrorException(\Throwable $e): void
	{
		$this->addError(new Error($e->getMessage()));
	}

	


	protected function returnJson(mixed $result): ?string
	{
		try {
			$encoded = Json::encode($result);
			return is_string($encoded) ? $encoded : null;
		} catch (\Throwable $e) {
			$this->addError(new Error($e->getMessage()));
		}

		return null;
	}
}
