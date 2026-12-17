<?php
/***** SPICE-HEADER-SPACEHOLDER *****/
namespace SpiceCRM\modules\OrgCharts;

use SpiceCRM\includes\SpiceBeans\api\handlers\SpiceBeanHandler;
use SpiceCRM\includes\SpiceBeans\SpiceBean;
use SpiceCRM\includes\SpiceBeans\BeanFactory;
use SpiceCRM\includes\utils\SpiceUtils;
use SpiceCRM\modules\OutputTemplates\handlers\pdf\ChromeLocalPdfHandler;

/**
 * a module to haneld org charts and assignment of org units
 */
class OrgChart extends SpiceBean
{
    /**
     * create an initial orgunit if the chart is new
     *
     * @param $check_notify
     * @param $fts_index_bean
     * @return int|string
     */
    public function save($check_notify = false, $fts_index_bean = true)
    {
        if($this->isNew()){
            if(!$this->id){
                $this->id = SpiceUtils::createGuid();
                $this->new_with_id = true;
            }

            /*
            $unit = BeanFactory::getBean('OrgUnits');
            $unit->name = 'new';
            $unit->orgchart_id = $this->id;
            $unit->assigned_user_id = $this->assigned_user_id;
            $unit->save();
            */
        }

        // save the parent
        return parent::save($check_notify, $fts_index_bean);
    }

    /**
     * the units of the org chart and the org charts linked below them, mapped for the chart view
     * @return array{orgunits: array<array<string, mixed>>, orgcharts: array<array<string, mixed>>}
     * @throws \Exception when the units or the linked org charts cannot be loaded
     */
    public function getUnits(): array
    {
        $beanHandler = new SpiceBeanHandler();
        return [
            'orgunits' => array_map(fn(SpiceBean $unit): array => $beanHandler->mapBean($unit), $this->get_linked_beans('orgunits', 'OrgUnit', [], 0, -99)),
            'orgcharts' => array_map(fn(SpiceBean $chart): array => $beanHandler->mapBean($chart), $this->get_linked_beans('orgcharts', 'OrgChart', [], 0, -99))
        ];
    }

    /**
     * the org chart drawn by the org chart renderer as png image with a white margin, rendered on the locally configured chrome
     * @return array{content: string, mimetype: string} the image base64 encoded with its mime type
     * @throws \Exception when the units cannot be loaded or chrome cannot render the chart
     */
    public function exportPng(): array
    {
        $chart = (new OrgChartRenderer())->render($this);
        $document = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>html, body { margin: 0; background: #fff; }</style></head><body>'
            . '<div id="orgchart-export" style="display: inline-block; padding: 16px; background: #fff">' . $chart . '</div>'
            . '</body></html>';

        return ['content' => ChromeLocalPdfHandler::getScreenshot($document, '#orgchart-export'), 'mimetype' => 'image/png'];
    }
}
