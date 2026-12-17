<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceTags;

use Exception;
use SpiceCRM\includes\ErrorHandlers\ForbiddenException;
use SpiceCRM\includes\SpiceFTSManager\ElasticHandler;
use SpiceCRM\modules\SpiceACL\SpiceACL;

/**
 * finds the tags used on the records of all indexed modules
 */
class SpiceTagsHandler
{
    /**
     * the tags containing the search term, case insensitive, with the number of records holding each, the most used first; an empty term returns the most used tags
     *
     * @param string $search
     * @return array<int, array{tag: string, count: int}>
     * @throws Exception when the search index cannot be queried
     */
    public function findTags(string $search): array
    {
        $query = [
            'size' => 0,
            '_source' => 'tags',
            # the include pattern of the aggregation does the matching, a match query misses short terms like 'KI'
            'query' => [
                'exists' => [
                    'field' => 'tags.agg'
                ]
            ],
            'aggs' => [
                'tags' => [
                    'terms' => [
                        'field' => 'tags.agg',
                        # appends the lowercase spelling so the include pattern below matches case insensitively
                        'script' => [
                            'source' => "_value + ';' + _value.toLowerCase()",
                            'lang' => 'painless'
                        ],
                        'include' => '.*' . $this->escapeRegex(mb_strtolower($search)) . '.*',
                        'order' => [
                            '_count' => 'desc'
                        ],
                        'size' => 100
                    ]
                ]
            ]
        ];

        $handler = new ElasticHandler();
        $response = $handler->queryArray('POST', $handler->indexPrefix . '*/_search', [], $query);

        $tags = [];
        foreach ($response['aggregations']['tags']['buckets'] ?? [] as $bucket) {
            $tags[] = ['tag' => explode(';', $bucket['key'])[0], 'count' => (int) $bucket['doc_count']];
        }

        usort($tags, fn(array $one, array $other): int => $other['count'] <=> $one['count'] ?: strcasecmp($one['tag'], $other['tag']));

        return $tags;
    }

    /**
     * ensures a user without the Application ACL action createtags only adds tags that are already in use
     *
     * @param string|null $previousTags the json tag list the record held before
     * @param string|null $tags the json tag list about to be saved
     * @return void
     * @throws ForbiddenException when a tag not used on any record yet is added without the right to create tags
     * @throws Exception when the search index cannot be queried
     */
    public function checkCreateAccess(?string $previousTags, ?string $tags): void
    {
        if (SpiceACL::getInstance()->checkAccess('Application', 'createtags')) return;

        $previous = array_map('mb_strtolower', $this->decodeTags($previousTags));
        foreach ($this->decodeTags($tags) as $tag) {
            if (in_array(mb_strtolower($tag), $previous) || $this->isTagInUse($tag)) continue;
            throw (new ForbiddenException('Not allowed to create the new tag ' . $tag . '.'))->setErrorCode('noTagCreate');
        }
    }

    /**
     * whether the tag is held by any indexed record, compared case insensitively
     *
     * @param string $tag
     * @return bool
     * @throws Exception when the search index cannot be queried
     */
    private function isTagInUse(string $tag): bool
    {
        foreach ($this->findTags($tag) as $foundTag) {
            if (mb_strtolower($foundTag['tag']) === mb_strtolower($tag)) return true;
        }
        return false;
    }

    /**
     * the tags of a json tag list, an empty list when it holds none
     *
     * @param string|null $tags
     * @return string[]
     */
    private function decodeTags(?string $tags): array
    {
        $decoded = json_decode(html_entity_decode($tags ?? ''), true);
        return is_array($decoded) ? array_filter($decoded, 'is_string') : [];
    }

    /**
     * escapes the characters that have a meaning in an Elasticsearch regular expression
     *
     * @param string $value
     * @return string
     */
    private function escapeRegex(string $value): string
    {
        return preg_replace('/([.?+*|{}\[\]()"\\\\#@&<>~])/', '\\\\$1', $value);
    }
}
