<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\GenerativeAI\handlers;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;

/**
 * runs a Gemini research agent (Deep Research) through the interactions API; the agent and its tools come from the handler config,
 * e.g. {"agent": "deep-research-preview-04-2026", "tools": ["google_search", "url_context"]}, the api key is the one of the handler
 */
class GeminiDeepResearchHandler extends GeminiHandler
{
    /**
     * the research agent used when the handler config does not set one
     */
    private const DEFAULT_AGENT = 'deep-research-preview-04-2026';

    /**
     * seconds between two status requests of a running research
     */
    private const POLL_INTERVAL = 20;

    /**
     * seconds a research may run when the handler config sets no timeout
     */
    private const DEFAULT_TIMEOUT = 3600;

    /**
     * research the input with the agent and wait for its report; with a response schema the report is turned into that JSON by a regular Gemini call
     * @param string|array|object $input
     * @param object|null $params
     * @return object the answer in the shape GeminiHandler returns it, the text in parts[0]->text
     * @throws \Exception
     */
    protected function requestContent(string|array|object $input, ?object $params): object
    {
        $report = $this->runResearch($this->toResearchInput($input));

        if (empty($params?->responseJsonSchema) && empty($params?->responseItemsSchema)) {
            return (object)['parts' => [(object)['text' => $report]]];
        }

        return parent::requestContent(
            "Turn the following research report into the requested JSON. Keep every fact and every source link of the report.\n\n" . $report,
            $params
        );
    }

    /**
     * the text parts of the input as one research brief, files are not handed to the agent
     * @param string|array|object $input
     * @return string
     */
    private function toResearchInput(string|array|object $input): string
    {
        $texts = array_filter(array_map(fn(AIInputPart $part) => $part->type == 'text' ? $part->content : null, $this->normalizeInput($input)));
        return implode("\n\n", $texts);
    }

    /**
     * start the research in the background and wait until the agent has finished it
     * @param string $brief
     * @return string the report
     * @throws Exception when the research fails or runs longer than the timeout
     */
    private function runResearch(string $brief): string
    {
        $interaction = $this->postJson($this->getEndpointUrl('/v1beta/interactions'), $this->getHeaders(), [
            'agent' => $this->config->agent ?? self::DEFAULT_AGENT,
            'input' => $brief,
            'tools' => array_map(fn(string $tool) => ['type' => $tool], $this->config->tools ?? ['google_search', 'url_context']),
            'background' => true,
        ], 'gemini_interactions');

        $deadline = time() + (int)($this->config->timeout ?? self::DEFAULT_TIMEOUT);

        while (($interaction->status ?? '') == 'in_progress') {
            if (time() > $deadline) {
                throw new Exception("Gemini research {$interaction->id} did not finish in time");
            }

            sleep(self::POLL_INTERVAL);
            $interaction = $this->getInteraction($interaction->id);
        }

        if (($interaction->status ?? '') != 'completed') {
            throw new Exception("Gemini research {$interaction->id} ended with status {$interaction->status}: " . json_encode($interaction->error ?? null));
        }

        return $this->getReportText($interaction);
    }

    /**
     * the current state of a research
     * @param string $interactionId
     * @return object
     * @throws Exception
     */
    private function getInteraction(string $interactionId): object
    {
        $request = SpiceCurlWrapper::getRequest($this->getEndpointUrl('/v1beta/interactions/' . $interactionId))->setRouteAlias('gemini_interactions');
        foreach ($this->getHeaders() as $name => $value) {
            $request->setHeaderOption($name, $value);
        }

        $response = $request->send();
        $interaction = $response->getJsonResponse(false);

        if ($response->getHttpCode() >= 400 || !is_object($interaction)) {
            throw new Exception("Gemini research $interactionId could not be read ({$response->getHttpCode()})");
        }

        return $interaction;
    }

    /**
     * the report of a finished research: the texts of all steps of the agent in their order, images are left out
     * @param object $interaction
     * @return string
     */
    private function getReportText(object $interaction): string
    {
        $texts = [];
        foreach ($interaction->steps ?? $interaction->outputs ?? [] as $step) {
            # the brief itself comes back as the first step
            if (($step->type ?? '') == 'user_input') continue;

            foreach ($step->content ?? [$step] as $content) {
                if (($content->type ?? '') == 'text' && !empty($content->text)) $texts[] = $content->text;
            }
        }

        return implode("\n\n", $texts);
    }

    /**
     * the headers of a request to the interactions API
     * @return array<string, string>
     */
    private function getHeaders(): array
    {
        return ['x-goog-api-key' => $this->config->api_key, 'Content-Type' => 'application/json'];
    }
}
