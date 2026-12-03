<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license https://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\MicrosoftTeams\tests;

use Piwik\Container\StaticContainer;
use Piwik\Http\EgressHostValidator;
use Piwik\Piwik;
use Piwik\Plugins\ScheduledReports\API;
use Piwik\Plugins\ScheduledReports\ScheduledReports;
use Piwik\Plugins\MicrosoftTeams\MicrosoftTeams;
use Piwik\Plugins\MicrosoftTeams\SystemSettings;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;
use Piwik\Version;

/**
 * @group MicrosoftTeams
 * @group MicrosoftTeamsTest
 * @group Plugins
 */
class ScheduledReportsTest extends IntegrationTestCase
{
    /**
     * @var ScheduledReports
     */
    private $reports;
    private $reportIds = array();

    public function setUp(): void
    {
        parent::setUp();

        $this->reports = new ScheduledReports();
        $this->setIdentity('userlogin');

        \Piwik\Plugin\Manager::getInstance()->loadPlugins(array('ScheduledReports', 'MicrosoftTeams'));
        \Piwik\Plugin\Manager::getInstance()->installLoadedPlugins();

        for ($i = 1; $i <= 4; $i++) {
            Fixture::createWebsite('2014-01-01 00:00:00');
        }
    }

    public function testAddReportShouldFailWhenRequiredFieldsNotSet()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('MicrosoftTeams_RequiredFieldsNotSet');

        $this->addReport('userlogin', 1);
    }

    public function testAddReportSuccess()
    {
        $this->setRequiredFields();

        $this->addReport($userLogin = 'userlogin', $idSite = 1);
        $this->assertHasReport($userLogin, $idSite);
    }

    public function testAddReportSuccessCsv()
    {
        $this->setRequiredFields();

        $this->addReport($userLogin = 'userlogin', $idSite = 2, 'csv');
        $this->assertHasReport($userLogin, $idSite);
    }

    public function testAddReportSuccessTsv()
    {
        $this->setRequiredFields();

        $this->addReport($userLogin = 'userlogin', $idSite = 3, 'tsv');
        $this->assertHasReport($userLogin, $idSite);
    }

    public function testAddReportFailureWhenInvalidReportType()
    {
        $this->setRequiredFields();
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('General_ExceptionInvalidReportRendererFormat');

        $this->addReport($userLogin = 'userlogin', $idSite = 3, 'html');
    }

    /**
     * @dataProvider getAlertData
     */
    public function testGetAlertMessage($alert, $expectedMessage)
    {
        $microsoftTeams = StaticContainer::get(MicrosoftTeams::class);
        Fixture::loadAllTranslations();
        $this->assertSame($expectedMessage, $microsoftTeams->getAlertMessage($alert, 'Unique Visitors', 'Visits Summary'));
    }

    public function testGetAlertMessageEscapesTheMetricAndReportName()
    {
        $microsoftTeams = StaticContainer::get(MicrosoftTeams::class);
        Fixture::loadAllTranslations();
        $alert = ['name' => 'Alert', 'siteName' => 'test.com', 'metric_condition' => 'greater_than', 'metric_matched' => '8', 'value_new' => '10', 'value_old' => '2', 'idsite' => 1];

        $message = $microsoftTeams->getAlertMessage($alert, "Metric <i>M</i>", "Goal <a href='https://example.com'>G</a> & co");

        $this->assertStringContainsString(
            "as the metric Metric &lt;i&gt;M&lt;/i&gt; in report Goal &lt;a href=&#039;https://example.com&#039;&gt;G&lt;/a&gt; &amp; co is 10",
            $message
        );
    }

    public function testGetAlertMessageDoesNotEncodeStoredNamesTwice()
    {
        $microsoftTeams = StaticContainer::get(MicrosoftTeams::class);
        Fixture::loadAllTranslations();
        $alert = ['name' => 'Alert', 'siteName' => 'test.com', 'metric_condition' => 'greater_than', 'metric_matched' => '8', 'value_new' => '10', 'value_old' => '2', 'idsite' => 1];

        $message = $microsoftTeams->getAlertMessage($alert, 'Metric &lt;i&gt;M&lt;/i&gt;', 'Sales &amp; Leads');

        $this->assertStringContainsString('as the metric Metric &lt;i&gt;M&lt;/i&gt; in report Sales &amp; Leads is 10', $message);
    }

    public function getAlertData()
    {
        return [
            [['name' => 'Alert1', 'siteName' => 'test.com', 'metric_condition' => 'less_than', 'metric_matched' => '5', 'value_new' => '1', 'value_old' => '2', 'idsite' => 1], 'Alert1 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary is 1 which is less than 5.'],
            [['name' => 'Alert2', 'siteName' => 'test.com', 'metric_condition' => 'greater_than', 'metric_matched' => '8', 'value_new' => '10', 'value_old' => '2', 'idsite' => 1], 'Alert2 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary is 10 which is greater than 8.'],
            [['name' => 'Alert3', 'siteName' => 'test.com', 'metric_condition' => 'decrease_more_than', 'metric_matched' => '5', 'value_new' => '8', 'value_old' => '15', 'idsite' => 1], 'Alert3 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary decreased more than 5 from 15 to 8.'],
            [['name' => 'Alert4', 'siteName' => 'test.com', 'metric_condition' => 'increase_more_than', 'metric_matched' => '5', 'value_new' => '30', 'value_old' => '20', 'idsite' => 1], 'Alert4 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary increased more than 5 from 20 to 30.'],
            [['name' => 'Alert5', 'siteName' => 'test.com', 'metric_condition' => 'percentage_decrease_more_than', 'metric_matched' => '5', 'value_new' => '8', 'value_old' => '15', 'idsite' => 1], 'Alert5 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary decreased more than 5% from 15 to 8.'],
            [['name' => 'Alert6', 'siteName' => 'test.com', 'metric_condition' => 'percentage_increase_more_than', 'metric_matched' => '5', 'value_new' => '30', 'value_old' => '20', 'idsite' => 1], 'Alert6 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary increased more than 5% from 20 to 30.'],
            [['name' => 'Alert7', 'siteName' => 'site A & B', 'metric_condition' => 'percentage_increase_more_than', 'metric_matched' => '5', 'value_new' => '30', 'value_old' => '20', 'idsite' => 1], 'Alert7 has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>site A &amp; B</a> as the metric Unique Visitors in report Visits Summary increased more than 5% from 20 to 30.'],
            [['name' => 'Alert &lt;b&gt;9&lt;/b&gt;', 'siteName' => 'site A &amp; B', 'metric_condition' => 'greater_than', 'metric_matched' => '8', 'value_new' => '10', 'value_old' => '2', 'idsite' => 1], 'Alert &lt;b&gt;9&lt;/b&gt; has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>site A &amp; B</a> as the metric Unique Visitors in report Visits Summary is 10 which is greater than 8.'],
            [['name' => 'Alert <b>8</b>', 'siteName' => 'test.com', 'metric_condition' => 'greater_than', 'metric_matched' => '8', 'value_new' => '10', 'value_old' => '2', 'idsite' => 1], 'Alert &lt;b&gt;8&lt;/b&gt; has been triggered for website <a href=\'http://localhost/tests/PHPUnit/proxy/index.php?idSite=1\'>test.com</a> as the metric Unique Visitors in report Visits Summary is 10 which is greater than 8.'],
        ];
    }

    public function testValidateReportParametersInvalidDisplayFormatAnswers400()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => 'invalidFormat'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersRequiredFieldsNotSetShouldThrowOauthException()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('MicrosoftTeams_RequiredFieldsNotSet');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookRequiredErrorMessage');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrInvalidException()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'WEBHOOK_URL'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException2()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookRequiredErrorMessage');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => ''];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException3()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://127.0.0.1/test.com'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException4()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://127.0.0.1'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    /**
     * @dataProvider provideWebhookUrlsWithHostsThatAreNotDnsNames
     */
    public function testValidateReportParametersShouldThrowMicrosoftTeamsWebhookUrlExceptionForHostsThatAreNotDnsNames($webhookUrl)
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY,
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => $webhookUrl,
        ];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldRejectLocalhostWebhook()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY,
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://localhost/webhook',
        ];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldRejectWebhookTargetingMatomoHost()
    {
        $this->setRequiredFields();
        \Piwik\Option::set('piwikUrl', 'https://victim.example/');

        $craftedWebhook = 'https://victim.example/wp-admin/admin.php?page=matomo-reporting'
            . '&module=API&method=API.get&trigger=archivephp&method=API.getBulkRequest'
            . '&urls[]=method%3DPrivacyManager.executeDataPurge';

        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY,
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => $craftedWebhook,
        ];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateCustomAlertReportParametersShouldRejectWebhookTargetingMatomoHost()
    {
        $this->setRequiredFields();
        \Piwik\Option::set('piwikUrl', 'https://victim.example/');

        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://victim.example/wp-admin/admin.php?module=API&method=API.get&trigger=archivephp',
        ];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateCustomAlertReportParametersShouldThrowMicrosoftTeamsWebhookUrInvalidException()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'WEBHOOK_URL'];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateCustomAlertReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException2()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookRequiredErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => ''];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateCustomAlertReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException3()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://127.0.0.1/test.com'];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateCustomAlertReportParametersShouldThrowMicrosoftTeamsWebhookUrlEmptyException4()
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://127.0.0.1'];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    /**
     * @dataProvider provideWebhookUrlsWithHostsThatAreNotDnsNames
     */
    public function testValidateCustomAlertReportParametersShouldThrowMicrosoftTeamsWebhookUrlExceptionForHostsThatAreNotDnsNames($webhookUrl)
    {
        $this->setRequiredFields();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => $webhookUrl];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateReportParametersMicrosoftTeamsShouldNotThrowAnyException()
    {
        $this->setRequiredFields();
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://webhook-url.example.com'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
        $this->assertNotEmpty($parameters);
    }

    public function testValidateCustomAlertReportParametersMicrosoftTeamsShouldNotThrowAnyException()
    {
        $this->setRequiredFields();
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://webhook-url.example.com'];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [&$parameters, 'teams']);
        $this->assertNotEmpty($parameters);
    }

    /**
     * @dataProvider provideWebhookUrlsSpellingALocalHostDifferently
     */
    public function testValidateReportParametersShouldRejectWebhookSpellingALocalHostDifferently($webhookUrl)
    {
        $this->setRequiredFields();
        \Piwik\Option::set('piwikUrl', 'https://victim.example/');

        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY,
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => $webhookUrl,
        ];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    /**
     * @dataProvider provideWebhookUrlsSpellingALocalHostDifferently
     */
    public function testValidateCustomAlertReportParametersShouldRejectWebhookSpellingALocalHostDifferently($webhookUrl)
    {
        $this->setRequiredFields();
        \Piwik\Option::set('piwikUrl', 'https://victim.example/');

        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => $webhookUrl];
        Piwik::postEvent('CustomAlerts.validateReportParameters', [$parameters, 'teams']);
    }

    public function testValidateReportParametersShouldRejectInternationalisedSpellingOfTheMatomoHost()
    {
        if (!function_exists('idn_to_ascii')) {
            $this->markTestSkipped('the intl extension is needed to fold an internationalised host name');
        }

        $this->setRequiredFields();
        \Piwik\Option::set('piwikUrl', 'https://xn--exmple-cua.test/');

        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode($this->getExpectedClientErrorCode());
        $this->expectExceptionMessage('MicrosoftTeams_IncomingWebhookInvalidErrorMessage');
        $parameters = [
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY,
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://exämple.test/hook',
        ];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teams']);
    }

    public function testValidateReportParametersMicrosoftTeamsShouldNotThrowAnyException2()
    {
        $this->setRequiredFields();
        $parameters = [ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DISPLAY_FORMAT_GRAPHS_ONLY, MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'http://webhook-url.example.com'];
        Piwik::postEvent('ScheduledReports.validateReportParameters', [&$parameters, 'teans']);
        $this->assertNotEmpty($parameters);
    }

    public function provideWebhookUrlsWithHostsThatAreNotDnsNames()
    {
        return [
            'public ipv4' => ['https://8.8.8.8/hook'],
            'private ipv4' => ['https://10.6.4.2'],
            'public ipv6' => ['https://[2001:4860:4860::8888]/hook'],
            'link local ipv6' => ['https://[fe80::1]/hook'],
            'ipv4 mapped ipv6' => ['https://[::ffff:169.254.169.254]/hook'],
            // forms curl resolves as an address literal through inet_aton
            'integer loopback alias' => ['http://2130706433:18081/hook'],
            'hexadecimal loopback alias' => ['http://0x7f000001/hook'],
            'shortened loopback alias' => ['http://127.1/hook'],
            'octal loopback alias' => ['http://0177.0.0.1/hook'],
            'hexadecimal and dotted loopback alias' => ['http://0x7f.1/hook'],
            'fully hexadecimal dotted loopback alias' => ['http://0x7f.0x0.0x0.0x1/hook'],
            // spellings curl does not resolve either, but they cannot name a Teams channel
            'percent encoded localhost' => ['https://%6c%6fcalhost/hook'],
            'host with an underscore' => ['https://in_ternal/hook'],
        ];
    }

    public function provideWebhookUrlsSpellingALocalHostDifferently()
    {
        return [
            'uppercase localhost' => ['https://LOCALHOST/hook'],
            'localhost with a trailing dot' => ['https://localhost./hook'],
            'matomo host in another case and with a trailing dot' => ['https://VICTIM.Example./hook'],
        ];
    }

    private function assertHasReport($login, $idSite)
    {
        $report = $this->getReport($login, $idSite);

        $this->assertNotEmpty($report, "Report for $login, $idSite should exist but does not");
    }

    private function getReport($login, $idSite)
    {
        $this->setIdentity($login);

        return API::getInstance()->getReports($idSite, 'day', $this->reportIds[$login . '_' . $idSite]);
    }

    private function addReport($login, $idSite, $reportFormat = 'pdf')
    {
        $this->setIdentity($login);

        $reportType   = 'teams';
        $reports      = array();
        $parameters   = array(
            MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://webhook-url.example.com',
            ScheduledReports::DISPLAY_FORMAT_PARAMETER => ScheduledReports::DEFAULT_DISPLAY_FORMAT,
            ScheduledReports::EVOLUTION_GRAPH_PARAMETER => ScheduledReports::EVOLUTION_GRAPH_PARAMETER_DEFAULT_VALUE,
        );

        $reportId = API::getInstance()->addReport($idSite, 'description', 'day', 3, $reportType, $reportFormat, $reports, $parameters);
        $this->reportIds[$login . '_' . $idSite] = $reportId;
    }

    private function setIdentity($login)
    {
        FakeAccess::$identity  = $login;
        FakeAccess::$superUser = true;
    }

    private function setRequiredFields()
    {
        $settings = StaticContainer::get(SystemSettings::class);
        $settings->clientID->setValue('clientID');
        $settings->clientSecret->setValue('clientSecret');
        $settings->tenantID->setValue('tenantID');
        $settings->teamID->setValue('teamID');
    }

    public function testSendReportEscapesTheReportSubjectInTheTeamsMessage()
    {
        $this->setRequiredFields();
        Fixture::loadAllTranslations();

        $webhookBodies = [];
        Piwik::addAction('Http.sendHttpRequest', function ($url, $params, &$response, &$status) use (&$webhookBodies) {
            $status = 200;
            if (strpos($url, 'login.microsoftonline.com') !== false) {
                $response = json_encode(['access_token' => 'token']);
            } elseif (strpos($url, '/sites/root') !== false) {
                $response = json_encode(['id' => 'siteID']);
            } elseif (strpos($url, '/drives/driveID/') !== false) {
                $response = json_encode(['webUrl' => 'https://files.example.com/report.pdf']);
            } elseif (strpos($url, '/drives') !== false) {
                $response = json_encode(['value' => [['id' => 'driveID']]]);
            } else {
                $webhookBodies[] = $params['body'];
                $response = '1';
            }
        });

        $report = [
            'idreport' => 1,
            'period' => 'day',
            'parameters' => [MicrosoftTeams::MS_TEAMS_INCOMING_WEBHOOK_URL_PARAMETER => 'https://webhook.example.com/hook'],
        ];
        StaticContainer::get(MicrosoftTeams::class)->sendReport(
            'teams',
            $report,
            'contents',
            'report.pdf',
            'prettyDate',
            "Site <b>A</b> & 'B'",
            'reportTitle',
            [],
            null,
            true
        );

        $this->assertCount(1, $webhookBodies);
        $this->assertSame(
            "Here is your Daily report for Site &lt;b&gt;A&lt;/b&gt; &amp; &#039;B&#039;."
            . "<br><a href='https://files.example.com/report.pdf'>report.pdf</a>",
            json_decode($webhookBodies[0], true)['text']
        );
    }

    public function provideContainerConfig()
    {
        return array(
            'Piwik\Access' => new FakeAccess(),
            // resolve the webhook host without a DNS lookup, so the request reaches the mocked HTTP layer
            EgressHostValidator::class => new EgressHostValidator(fn() => ['93.184.215.14'], []),
        );
    }

    private function getExpectedClientErrorCode(): int
    {
        return version_compare(Version::VERSION, '6.1.0-alpha', '>=') ? 400 : 0;
    }
}
