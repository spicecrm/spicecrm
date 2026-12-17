<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\includes\SpiceOfficeTemplate;

use ReflectionMethod;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceTemplateCompiler\Compiler;

/**
 * list placeholders of an office template, e.g. {{bean.changeHistory[].revision}}: the path before [] names a list of records,
 * a link field or a method of the bean declared to return an array of beans, and the path after it is compiled for every record.
 * The office template service repeats the table row holding them once per record.
 */
class SpiceOfficeTemplateList
{
    /** marks a list placeholder, between the list and the path compiled per record */
    const LIST_MARK = '[]';

    /**
     * whether the variable is a list placeholder
     * @param string $variable
     * @return bool
     */
    public static function isListVariable(string $variable): bool
    {
        return str_contains($variable, self::LIST_MARK);
    }

    /**
     * the values of the list variables: per variable one entry per record of its list, compiled against that record
     * @param string[] $variables the list variables, e.g. bean.changeHistory[].released_date | dateFormat:'d.m.Y'
     * @param SpiceBean $bean the record the lists are taken from
     * @param Compiler $compiler
     * @return array<string, string[]> the values keyed by variable
     */
    public static function getValues(array $variables, SpiceBean $bean, Compiler $compiler): array
    {
        $lists = [];
        $values = [];
        foreach ($variables as $variable) {
            [$listPath, $itemPath] = explode(self::LIST_MARK, $variable, 2);
            $listPath = trim($listPath);
            $lists[$listPath] ??= self::resolveList($listPath, $bean);

            $values[$variable] = array_map(
                fn(SpiceBean $item) => self::compileItem($itemPath, $item, $compiler),
                $lists[$listPath]
            );
        }

        return $values;
    }

    /**
     * the path after the list mark compiled against one record of the list, the record's summary text when the path is empty
     * @param string $itemPath e.g. .released_date | dateFormat:'d.m.Y'
     * @param SpiceBean $item
     * @param Compiler $compiler
     * @return string
     */
    private static function compileItem(string $itemPath, SpiceBean $item, Compiler $compiler): string
    {
        $itemPath = trim($itemPath);
        if ($itemPath === '') return (string) $item->get_summary_text();

        return SpiceOfficeTemplate::compileVariable($compiler, 'bean' . $itemPath, $item);
    }

    /**
     * the records the list path names, e.g. bean.changeHistory or bean.document.documentrevisions: every part but the last follows a link or relate field to one record
     * @param string $listPath
     * @param SpiceBean $bean
     * @return SpiceBean[] empty when the path cannot be resolved
     */
    private static function resolveList(string $listPath, SpiceBean $bean): array
    {
        $parts = explode('.', $listPath);
        if (array_shift($parts) !== 'bean' || empty($parts)) return [];

        $listPart = array_pop($parts);
        foreach ($parts as $part) {
            $bean = self::followField($bean, $part);
            if (!$bean) return [];
        }

        if (self::isListMethod($bean, $listPart)) {
            return array_values(array_filter($bean->{$listPart}(), fn($item) => $item instanceof SpiceBean));
        }
        if (($bean->field_defs[$listPart]['type'] ?? '') === 'link') {
            return array_values($bean->get_linked_beans($listPart));
        }

        return [];
    }

    /**
     * the record a link or relate field of the bean points to, the first one of a link
     * @param SpiceBean $bean
     * @param string $fieldName
     * @return SpiceBean|null
     */
    private static function followField(SpiceBean $bean, string $fieldName): ?SpiceBean
    {
        $field = $bean->field_defs[$fieldName] ?? [];
        switch ($field['type'] ?? '') {
            case 'link':
                return $bean->get_linked_beans($fieldName)[0] ?? null;
            case 'relate':
                $id = $bean->{$field['id_name'] ?? ''} ?? null;
                return !empty($id) && !empty($field['module']) ? (BeanFactory::getBean($field['module'], $id) ?: null) : null;
            default:
                return null;
        }
    }

    /**
     * whether the template may call the method as list: public, without required parameters and declared to return an array, so no other method of the bean, e.g. save, can be reached from a template
     * @param SpiceBean $bean
     * @param string $methodName
     * @return bool
     */
    private static function isListMethod(SpiceBean $bean, string $methodName): bool
    {
        if (!method_exists($bean, $methodName)) return false;

        $method = new ReflectionMethod($bean, $methodName);
        $returnType = $method->getReturnType();

        return $method->isPublic() && !$method->isStatic() && $method->getNumberOfRequiredParameters() === 0
            && $returnType !== null && $returnType->getName() === 'array';
    }
}
