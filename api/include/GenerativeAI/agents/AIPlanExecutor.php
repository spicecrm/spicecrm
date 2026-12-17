<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\agents;

use SpiceCRM\includes\GenerativeAI\agents\interfaces\AIProgressListener;
use Psr\Http\Message\ServerRequestInterface as Request;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;
use SpiceCRM\includes\utils\SpiceUtils;

/**
 * executes the approved changes of an assistant plan by replaying the recorded tool calls in order as the current user, stopping at the first failure
 */
class AIPlanExecutor
{
    /**
     * toolboxes per tool scope set, built once per execution
     * @var array<string, AIToolbox>
     */
    private array $toolboxes = [];

    /**
     * ids of the selected calls that are not applied after the execution: all of them after a rollback, the failed and the following ones otherwise
     * @var string[]
     */
    private array $pendingIds = [];

    /**
     * @param Request $request the request the calls are dispatched in
     * @param AIProgressListener|null $progress receives one step per executed change
     * @param AIMetaTool[] $metaTools the meta tools of the session: they prepare the arguments, the order and the outcome of the executed calls and end the execution
     */
    public function __construct(private readonly Request $request, private readonly ?AIProgressListener $progress = null, private readonly array $metaTools = [])
    {
    }

    /**
     * executes the planned calls whose id is in actionIds and returns one result per selected call
     * @param array $plan the session plan, see AIOrchestrator
     * @param string[] $actionIds
     * @return array[]
     * @throws \Exception
     */
    public function execute(array $plan, array $actionIds): array
    {
        try {
            return $this->executeCalls($plan, $actionIds);
        } finally {
            foreach ($this->metaTools as $metaTool) {
                $metaTool->finishExecution();
            }
        }
    }

    /**
     * executes the selected calls in order, rolling them back after a failure while no schema change committed them
     * @param array $plan
     * @param string[] $actionIds
     * @return array[]
     * @throws \Exception
     */
    private function executeCalls(array $plan, array $actionIds): array
    {
        $results = [];
        $failed = false;
        $schemaChanged = false;

        foreach ($this->getOrderedCalls($plan) as [$section, $call]) {
            if (!in_array($call['id'], $actionIds, true)) continue;

            if ($failed) {
                $this->pendingIds[] = $call['id'];
            }

            $result = [
                'resultId' => SpiceUtils::createGuid(),
                'actionId' => $call['id'],
                'module' => $call['arguments']['beanName'] ?? null,
                'description' => $call['description'],
                'id' => reset($call['generatedIds']) ?: ($call['arguments']['beanId'] ?? $call['arguments']['id'] ?? null),
                'summary' => $call['description'],
            ];

            if ($failed) {
                $results[] = $result + ['success' => false, 'error' => 'not executed because an earlier change failed'];
                continue;
            }

            $toolbox = $this->getToolbox($call['scopes']);
            $outcome = $toolbox->call($call['tool'], $call['arguments']);

            foreach ($this->metaTools as $metaTool) {
                [$outcome, $result] = $metaTool->afterCall($call, $outcome, $result);
            }

            $failed = $outcome['isError'];
            $results[] = $result + ['success' => !$failed, 'error' => $failed ? $outcome['content'] : null];
            $this->progress?->onStep($section['agent'], AIProgressListener::KIND_EXECUTED, $call['description'], $failed);

            if ($failed) {
                $this->pendingIds[] = $call['id'];
            } elseif ($toolbox->executesDDL($call['tool'])) {
                $schemaChanged = true;
            }
        }

        return $failed && !$schemaChanged ? $this->rollback($results, $actionIds) : $results;
    }

    /**
     * the planned calls of all sections in execution order, as the meta tools of the session arrange them
     * @param array $plan
     * @return array<array{0: array, 1: array}> pairs of section and call
     */
    private function getOrderedCalls(array $plan): array
    {
        $calls = [];
        $sections = [];

        foreach ($plan['sections'] ?? [] as $section) {
            foreach ($section['calls'] as $call) {
                $calls[] = $call;
                $sections[$call['id']] = $section;
            }
        }

        foreach ($this->metaTools as $metaTool) {
            $calls = $metaTool->orderCalls($calls);
        }

        return array_map(fn(array $call): array => [$sections[$call['id']], $call], array_values($calls));
    }

    /**
     * true if a change failed; the ids of the changes still to apply are in getPendingIds()
     * @return bool
     */
    public function hasFailed(): bool
    {
        return !empty($this->pendingIds);
    }

    /**
     * the ids of the selected changes that are not applied and stay in the plan
     * @return string[]
     */
    public function getPendingIds(): array
    {
        return $this->pendingIds;
    }

    /**
     * rolls back every change of the execution and marks the successful results as rolled back; only possible while no schema change committed the transaction
     * @param array[] $results
     * @param string[] $actionIds
     * @return array[]
     * @throws \Exception
     */
    private function rollback(array $results, array $actionIds): array
    {
        DBManagerFactory::getInstance()->transactionRollback();
        $this->pendingIds = $actionIds;


        return array_map(fn(array $result): array => $result['success'] ? ['success' => false, 'error' => 'undone because a later change failed - nothing of the plan was applied'] + $result : $result, $results);
    }

    /**
     * returns the toolbox of a tool scope set
     * @param string[] $scopes
     * @return AIToolbox
     * @throws \Exception
     */
    private function getToolbox(array $scopes): AIToolbox
    {
        $key = implode(',', $scopes);

        if (!isset($this->toolboxes[$key])) {
            $this->toolboxes[$key] = new AIToolbox($scopes, $this->request);
            $this->toolboxes[$key]->setMetaTools($this->metaTools);
        }

        return $this->toolboxes[$key];
    }
}
