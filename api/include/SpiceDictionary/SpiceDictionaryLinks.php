<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceDictionary;

use SpiceCRM\includes\ErrorHandlers\BadRequestException;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceDictionary\database\DBManagerFactory;

/**
 * several links of one bean to the same related module, read like a single SpiceDictionaryLink:
 * every related record once, carrying the names of the links it is related through in relatedlinks
 */
class SpiceDictionaryLinks
{
    /**
     * the bean the links belong to
     */
    private SpiceBean $focus;

    /**
     * the links to read, by link name
     * @var array<string, SpiceDictionaryLink>
     */
    private array $links = [];

    /**
     * the module all links point to
     */
    private string $relatedModule;

    /**
     * an empty bean of the related module, for its table and field definitions
     */
    private SpiceBean $relatedSeed;

    /**
     * @param SpiceDictionaryLink[] $links loaded links of the same bean, all pointing to the same module
     * @throws BadRequestException when no link is given, the links belong to different beans or point to different modules, or a link builds no query
     */
    public function __construct(array $links)
    {
        if (empty($links)) {
            throw (new BadRequestException('At least one link is required.'))->setErrorCode('noLinks');
        }

        foreach ($links as $link) {
            $this->addLink($link);
        }

        $this->relatedSeed = BeanFactory::getBean($this->relatedModule);
    }

    /**
     * the name of the module on the other side of the links
     * @return string
     */
    public function getRelatedModuleName(): string
    {
        return $this->relatedModule;
    }

    /**
     * the bean the links belong to
     * @return SpiceBean
     */
    public function getFocus(): SpiceBean
    {
        return $this->focus;
    }

    /**
     * the related records of a page, each once with the names of its links in relatedlinks
     * @param array{where?: string, deleted?: int, offset?: int, limit?: int, sort?: array{sortfield?: string, sortdirection?: string}} $params
     * where is a condition on the related table, searchterm and other SpiceDictionaryLink parameters are not evaluated
     * @return SpiceBean[]
     * @throws \Exception when a query fails
     */
    public function getBeans(array $params = []): array
    {
        $db = DBManagerFactory::getInstance();
        $table = $this->relatedSeed->_tablename;

        $query = "SELECT $table.id FROM $table WHERE " . $this->getRecordWhere($params) . ' ORDER BY ' . $this->getOrderBy($params['sort'] ?? []);
        $result = $db->limitQuery($query, (int)($params['offset'] ?? 0), (int)($params['limit'] ?? 5));

        $relatedLinks = [];
        while ($row = $db->fetchByAssoc($result)) {
            $relatedLinks[$row['id']] = [];
        }

        $beans = [];
        foreach ($this->addLinkNames($relatedLinks) as $relatedId => $linkNames) {
            $bean = BeanFactory::getBean($this->relatedModule, $relatedId);
            if (!$bean) continue;

            $bean->relatedlinks = $linkNames;
            $beans[] = $bean;
        }

        return $beans;
    }

    /**
     * the number of distinct records related through any of the links
     * @param array{where?: string, deleted?: int} $params where is a condition on the related table
     * @return int
     * @throws \Exception when the query fails
     */
    public function getBeanCount(array $params = []): int
    {
        $db = DBManagerFactory::getInstance();
        $table = $this->relatedSeed->_tablename;

        $row = $db->fetchOne("SELECT count(*) recordcount FROM $table WHERE " . $this->getRecordWhere($params));

        return (int)($row['recordcount'] ?? 0);
    }

    /**
     * adds a link to read, checking it belongs to the same bean and points to the same module as the ones before
     * @param SpiceDictionaryLink $link
     * @return void
     * @throws BadRequestException when the link belongs to another bean, points to another module or builds no query
     */
    private function addLink(SpiceDictionaryLink $link): void
    {
        $linkName = $link->getName();
        $this->focus ??= $link->getFocus();

        if ($link->getFocus() !== $this->focus) {
            throw (new BadRequestException("Link $linkName belongs to another record."))->setErrorCode('linksOfDifferentBeans');
        }

        $module = $link->getRelatedModuleName();
        $this->relatedModule ??= $module;

        if ($module !== $this->relatedModule) {
            throw (new BadRequestException("Link $linkName points to $module, not to {$this->relatedModule}."))->setErrorCode('linksOfDifferentModules');
        }

        # the many side of a one-to-many relationship builds no query of its own
        if (!$link->getQuery()) {
            throw (new BadRequestException("Link $linkName cannot be combined with other links."))->setErrorCode('linkWithoutQuery');
        }

        $this->links[$linkName] = $link;
    }

    /**
     * the union of the link queries, one row per link and related id
     * @return string
     */
    private function getLinksUnion(): string
    {
        $selects = [];

        foreach (array_values($this->links) as $index => $link) {
            $selects[] = "SELECT '{$link->getName()}' linkname, linkquery$index.id FROM ({$link->getQuery()}) linkquery$index";
        }

        return implode(' UNION ALL ', $selects);
    }

    /**
     * the where clause that selects the related records of all links, with the optional where condition
     * @param array{where?: string, deleted?: int} $params
     * @return string
     */
    private function getRecordWhere(array $params): string
    {
        $table = $this->relatedSeed->_tablename;
        $deleted = !empty($params['deleted']) ? 1 : 0;
        $where = ["$table.deleted = $deleted", "$table.id IN (SELECT linksunion.id FROM (" . $this->getLinksUnion() . ") linksunion)"];

        if (!empty($params['where'])) $where[] = "({$params['where']})";

        return implode(' AND ', $where);
    }

    /**
     * the order by clause, the requested database field of the related module or the newest records first
     * @param array{sortfield?: string, sortdirection?: string} $sort
     * @return string
     */
    private function getOrderBy(array $sort): string
    {
        $table = $this->relatedSeed->_tablename;
        $fieldDef = $this->relatedSeed->field_defs[$sort['sortfield'] ?? ''] ?? null;
        $isDbField = $fieldDef && ($fieldDef['source'] ?? 'db') != 'non-db';

        if (!$isDbField) {
            return isset($this->relatedSeed->field_defs['date_entered']) ? "$table.date_entered DESC, $table.id" : "$table.id";
        }

        $direction = strtoupper($sort['sortdirection'] ?? '') === 'DESC' ? 'DESC' : 'ASC';

        return "$table.{$fieldDef['name']} $direction, $table.id";
    }

    /**
     * fills in the names of the links each record of the page is related through, in the order of the links
     * @param array<string, string[]> $page
     * @return array<string, string[]>
     * @throws \Exception when the query fails
     */
    private function addLinkNames(array $page): array
    {
        if (empty($page)) return $page;

        $db = DBManagerFactory::getInstance();
        $ids = implode("','", array_map(fn(string $id): string => $db->quote($id), array_keys($page)));
        $result = $db->query("SELECT linksunion.linkname, linksunion.id FROM (" . $this->getLinksUnion() . ") linksunion WHERE linksunion.id IN ('$ids')");

        while ($row = $db->fetchByAssoc($result)) {
            if (!in_array($row['linkname'], $page[$row['id']])) $page[$row['id']][] = $row['linkname'];
        }

        foreach ($page as &$linkNames) {
            $linkNames = array_values(array_intersect(array_keys($this->links), $linkNames));
        }

        return $page;
    }
}
