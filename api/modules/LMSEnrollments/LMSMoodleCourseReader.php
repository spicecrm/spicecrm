<?php
/***** SPICE-HEADER-SPACEHOLDER *****/

namespace SpiceCRM\modules\LMSEnrollments;

use SpiceCRM\includes\ErrorHandlers\Exception;
use SpiceCRM\includes\ErrorHandlers\ServiceUnavailableException;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlRequest;
use SpiceCRM\includes\SpiceCurlWrapper\SpiceCurlWrapper;
use SpiceCRM\includes\SugarObjects\SpiceConfig;
use Throwable;

/**
 * reads the text of a Moodle course through the Moodle web services: section summaries, activity descriptions, labels and pages
 */
class LMSMoodleCourseReader
{
    /**
     * the characters of course text handed to the assessment at most
     */
    private const MAX_TEXT_LENGTH = 100000;

    /**
     * true when the Moodle url and the web service token are configured
     * @return bool
     */
    public static function isConfigured(): bool
    {
        return !empty(self::getSetting('url')) && !empty(self::getSetting('wstoken'));
    }

    /**
     * the id of the Moodle course an LTI content of the configured Moodle stands for, found by its title; null when the content comes from another tool, Moodle is not configured or not exactly one course has the title
     * @param string $title the title of the content
     * @param string $launchUrl the launch url of the content
     * @return int|null
     */
    public static function findCourseId(string $title, string $launchUrl): ?int
    {
        if (!self::isConfigured() || $title === '' || parse_url($launchUrl, PHP_URL_HOST) !== parse_url(self::getSetting('url'), PHP_URL_HOST)) return null;

        try {
            $courses = self::call('core_course_get_courses', []);
        } catch (\Throwable) {
            return null;
        }
        $matches = array_values(array_filter($courses, fn(array $course): bool => (int)($course['categoryid'] ?? 0) > 0
            && mb_strtolower(html_entity_decode((string)$course['fullname'], ENT_QUOTES | ENT_HTML5)) === mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5))));

        return count($matches) === 1 ? (int)$matches[0]['id'] : null;
    }

    /**
     * the text of the course: every section with its summary and the descriptions and page contents of its activities
     * @param int $courseId the id of the course in Moodle
     * @return string
     * @throws ServiceUnavailableException when Moodle is not configured or does not answer
     * @throws Exception when Moodle refuses the call
     */
    public static function getCourseText(int $courseId): string
    {
        $pages = [];
        foreach (self::call('mod_page_get_pages_by_courses', ['courseids' => [$courseId]])['pages'] ?? [] as $page) {
            $pages[(int)$page['coursemodule']] = (string)$page['content'];
        }

        $text = [];
        foreach (self::call('core_course_get_contents', ['courseid' => $courseId]) as $section) {
            $text[] = '# ' . ($section['name'] ?? '');
            $text[] = self::toText($section['summary'] ?? '');
            foreach ($section['modules'] ?? [] as $module) {
                if (!empty($module['name']) && $module['modname'] !== 'label') $text[] = '## ' . $module['name'];
                $text[] = self::toText($module['description'] ?? '');
                $text[] = self::toText($pages[(int)$module['id']] ?? '');
            }
        }

        return mb_substr(trim(implode("\n", array_filter($text, fn(string $line): bool => trim($line) !== ''))), 0, self::MAX_TEXT_LENGTH);
    }

    /**
     * calls a Moodle web service function with the configured token
     * @param string $function
     * @param array $arguments
     * @return array the decoded answer
     * @throws ServiceUnavailableException when Moodle is not configured or does not answer
     * @throws Exception when Moodle refuses the call
     */
    private static function call(string $function, array $arguments): array
    {
        if (!self::isConfigured()) {
            throw new ServiceUnavailableException('the Moodle web services are not configured');
        }

        try {
            $answer = SpiceCurlWrapper::postRequest(rtrim(self::getSetting('url'), '/') . '/webservice/rest/server.php')
                ->setRouteAlias('moodle_webservice_' . $function)
                ->setContentType(SpiceCurlRequest::CONTENT_TYPE_FORM)
                ->setPostFields(array_merge($arguments, ['wstoken' => self::getSetting('wstoken'), 'wsfunction' => $function, 'moodlewsrestformat' => 'json']))
                ->setConfiguredProxy()
                ->send()
                ->getJsonResponse(true);
        } catch (Throwable $e) {
            throw new ServiceUnavailableException('Moodle does not answer: ' . $e->getMessage());
        }

        if (!is_array($answer) || isset($answer['exception'])) {
            throw new Exception('Moodle refused ' . $function . ': ' . ($answer['message'] ?? 'no answer'));
        }

        return $answer;
    }

    /**
     * the plain text of a Moodle html content
     * @param string $html
     * @return string
     */
    private static function toText(string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h\d|\/div)[^>]*>/i', "\n", $html)), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace("/[ \t]+/", ' ', preg_replace("/\n\s*\n+/", "\n", $text)));
    }

    /**
     * a setting of the Moodle web services, category moodle
     * @param string $name url or wstoken
     * @return string
     */
    private static function getSetting(string $name): string
    {
        return trim((string)SpiceConfig::getInstance()->get('moodle.' . $name, ''));
    }
}
