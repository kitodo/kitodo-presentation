<?php

/**
 * (c) Kitodo. Key to digital objects e.V. <contact@kitodo.org>
 *
 * This file is part of the Kitodo and TYPO3 projects.
 *
 * @license GNU General Public License version 3 or later.
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Kitodo\Dlf\Tests\Functional\Controller;

use Kitodo\Dlf\Controller\BasketController;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Session\UserSession;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

class BasketControllerTest extends AbstractControllerTestCase
{
    private const SESSION_ID = 'basket-test-session';

    private const RECORD_ID = 'oai:de:slub-dresden:db:id-476251419';

    private static array $databaseFixtures = [
        __DIR__ . '/../../Fixtures/Controller/documents.csv',
        __DIR__ . '/../../Fixtures/Controller/pages.csv',
        __DIR__ . '/../../Fixtures/Controller/solrcores.csv'
    ];

    private static array $settings = [
        'storagePid' => 2,
        'pdfgenerate' => 'https://pdf.example.org/generate/',
        'pdfdownload' => 'https://pdf.example.org/download/',
        'pdfprint' => 'https://pdf.example.org/print/',
        'pdfparams' => '##docId##,##startpage##,##endpage##,##startx##,##starty##,##endx##,##endy##,##rotation##',
        'pdfparamseparator' => '*',
        'targetBasket' => 1,
    ];

    /**
     * @var array<string, mixed> Session data of the frontend user, e.g. the flash messages
     */
    private array $sessionData = [];

    /**
     * @var MailMessage[] Mails sent by the controller
     */
    private array $sentMails = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpData(self::$databaseFixtures);
    }

    public function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function canAddEntries(): void
    {
        // single page from the page view
        $response = $this->processBasketRequest('add', [
            'addToBasket' => '1', 'id' => '1001', 'startpage' => '5', 'endpage' => '5',
            'startX' => '', 'startY' => '', 'endX' => '', 'endY' => '', 'rotation' => ''
        ]);
        $this->assertEquals(303, $response->getStatusCode());
        $this->assertEquals(['1001_5_5'], array_keys($this->getStoredEntries()));

        // identical entry is only added once
        $this->processBasketRequest('add', [
            'addToBasket' => '1', 'id' => '1001', 'startpage' => '5', 'endpage' => '5'
        ]);
        $this->assertEquals(['1001_5_5'], array_keys($this->getStoredEntries()));

        // cutout of a page
        $this->processBasketRequest('add', [
            'addToBasket' => '1', 'id' => '1001', 'startpage' => '7', 'endpage' => '7',
            'startX' => '100', 'startY' => '200', 'endX' => '400', 'endY' => '500', 'rotation' => '0'
        ]);
        // whole document from the list view
        $this->processBasketRequest('add', [
            'addToBasket' => 'list', 'id' => '1001', 'startpage' => '1'
        ]);
        // structure element from the table of contents (LOG_0005 covers pages 3-7)
        $this->processBasketRequest('add', [
            'addToBasket' => 'toc', 'id' => '1001', 'startpage' => '3', 'logId' => 'LOG_0005'
        ]);

        $entries = $this->getStoredEntries();
        $this->assertEquals(['1001_5_5', '1001_7_7_100_400', '1001_1_76', '1001_3_7'], array_keys($entries));
        $this->assertEquals(
            ['id' => '1001', 'startpage' => 7, 'endpage' => 7, 'startX' => 100, 'startY' => 200, 'endX' => 400, 'endY' => 500, 'rotation' => 0],
            $entries['1001_7_7_100_400']
        );
        $this->assertEquals(76, $entries['1001_1_76']['endpage']);
        $this->assertEquals(7, $entries['1001_3_7']['endpage']);
    }

    #[Test]
    public function canIgnoreAddingMissingDocument(): void
    {
        $this->processBasketRequest('add', ['addToBasket' => '1', 'id' => '999999', 'startpage' => '1']);
        $this->assertEquals([], $this->getStoredEntries());
    }

    #[Test]
    public function canListEntries(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $templateHtml = '<html>{countDocs}
<f:for each="{entries}" as="entry">{entry.key}: {entry.BASKETDATA.title} ({entry.BASKETDATA.info}) {entry.BASKETDATA.downloadUrl}
</f:for></html>';
        $response = $this->processBasketRequest('main', [], $templateHtml);

        $response->getBody()->rewind();
        $expected = '<html>3
1001_1_76: 10 Keyboard pieces - Go. S. 658 (Page 1-76) https://pdf.example.org/generate/' . self::RECORD_ID . ',1,76,,,,,
1001_5_5: 10 Keyboard pieces - Go. S. 658 (Page 5) https://pdf.example.org/generate/' . self::RECORD_ID . ',5,,,,,
1001_7_7_100_400: 10 Keyboard pieces - Go. S. 658 (Cutout Page 7) https://pdf.example.org/generate/' . self::RECORD_ID . ',7,100,200,400,500,0
</html>';
        $this->assertEquals($expected, $response->getBody()->getContents());
    }

    #[Test]
    public function canListEmptyBasket(): void
    {
        $response = $this->processBasketRequest('main', [], '<html>{countDocs}<f:for each="{entries}" as="entry">{entry.key}</f:for></html>');

        $response->getBody()->rewind();
        $this->assertEquals('<html>0</html>', $response->getBody()->getContents());
    }

    #[Test]
    public function canRemoveEntries(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $response = $this->processBasketRequest('basket', [
            'basket_action' => 'remove',
            'selected' => ['1001_1_76', '1001_7_7_100_400'],
        ]);
        $this->assertEquals(303, $response->getStatusCode());
        $this->assertEquals(['1001_5_5'], array_keys($this->getStoredEntries()));

        // removing the last entry leaves an empty basket
        $this->processBasketRequest('basket', ['basket_action' => 'remove', 'selected' => ['1001_5_5']]);
        $this->assertEquals([], $this->getStoredEntries());
        $this->assertSame('', $this->getStoredDocIds());
    }

    #[Test]
    public function canIgnoreRemovingFromMissingBasket(): void
    {
        $response = $this->processBasketRequest('basket', ['basket_action' => 'remove', 'selected' => ['1001_5_5']]);
        $this->assertEquals(303, $response->getStatusCode());
        $this->assertFalse($this->getStoredDocIds());
        $this->assertEquals(['Please select at least one entry.'], $this->getMessages());
    }

    #[Test]
    public function requiresSelectedEntries(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        // Nothing selected (only the hidden field of the checkboxes is submitted)
        $response = $this->processBasketRequest('basket', ['basket_action' => 'download', 'selected' => '']);
        $this->assertEquals(303, $response->getStatusCode());
        $this->assertStringNotContainsString('pdf.example.org', $response->getHeaderLine('Location'));
        $this->assertEquals(['Please select at least one entry.'], $this->getMessages());

        // Keys of entries that are not in the basket are ignored, the stored entries remain unchanged.
        $this->processBasketRequest('basket', ['basket_action' => 'remove', 'selected' => ['1001_9_9', ['id' => '1001']]]);
        $this->assertEquals(['Please select at least one entry.'], $this->getMessages());
        $this->assertCount(3, $this->getStoredEntries());
    }

    #[Test]
    public function canDownloadSelectedEntries(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $response = $this->processBasketRequest('basket', [
            'basket_action' => 'download',
            'selected' => ['1001_5_5', '1001_7_7_100_400', '1001_9_9'],
        ]);

        // One URL with the stored values of all selected entries
        $this->assertEquals(303, $response->getStatusCode());
        $this->assertEquals(
            'https://pdf.example.org/generate/' . self::RECORD_ID . ',5,,,,,*' . self::RECORD_ID . ',7,100,200,400,500,0',
            $response->getHeaderLine('Location')
        );
    }

    #[Test]
    public function canSendMail(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket_mail_printer.csv');

        $response = $this->processBasketRequest('basket', [
            'basket_action' => 'mail',
            'mail' => '1',
            'selected' => ['1001_1_76', '1001_5_5'],
        ]);

        $this->assertEquals(303, $response->getStatusCode());
        $this->assertEquals(['The mail was sent to reader@example.org.'], $this->getMessages());
        $this->assertCount(1, $this->sentMails);
        $mail = $this->sentMails[0];
        $pdfUrl = 'https://pdf.example.org/download/' . self::RECORD_ID . ',1,76,,,,,*' . self::RECORD_ID . ',5,,,,,';
        $this->assertEquals([new Address('reader@example.org', 'Reader')], $mail->getTo());
        $this->assertStringContainsString('- 10 Keyboard pieces - Go. S. 658 (Page 1-76)', (string) $mail->getTextBody());
        $this->assertStringContainsString($pdfUrl, (string) $mail->getTextBody());
        $this->assertStringContainsString('<a href="' . htmlspecialchars($pdfUrl) . '">', (string) $mail->getHtmlBody());
        $this->assertEquals([['label' => 'Mail: reader@example.org', 'file_name' => $pdfUrl, 'count_pages' => 77, 'pid' => 2]], $this->getActionLog());
    }

    #[Test]
    public function requiresMailRecipient(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $this->processBasketRequest('basket', ['basket_action' => 'mail', 'mail' => '0', 'selected' => ['1001_5_5']]);

        $this->assertEquals(['Please choose a recipient.'], $this->getMessages());
        $this->assertEquals([], $this->sentMails);
        $this->assertEquals([], $this->getActionLog());
    }

    #[Test]
    public function showsMessageIfMailCannotBeSent(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket_mail_printer.csv');

        $this->processBasketRequest('basket', ['basket_action' => 'mail', 'mail' => '1', 'selected' => ['1001_5_5']], mailerFails: true);

        $this->assertEquals(['The mail could not be sent.'], $this->getMessages());
        $this->assertEquals([], $this->getActionLog());
    }

    #[Test]
    public function canPrintWithDefaultPrintService(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $response = $this->processBasketRequest('basket', ['basket_action' => 'print', 'printer' => '0', 'selected' => ['1001_5_5']]);

        $printUrl = 'https://pdf.example.org/print/' . self::RECORD_ID . ',5,,,,,';
        $this->assertEquals($printUrl, $response->getHeaderLine('Location'));
        $this->assertEquals([['label' => 'Print: default', 'file_name' => $printUrl, 'count_pages' => 1, 'pid' => 2]], $this->getActionLog());
    }

    #[Test]
    public function canPrintWithSelectedPrinter(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket_mail_printer.csv');

        $response = $this->processBasketRequest('basket', ['basket_action' => 'print', 'printer' => '1', 'selected' => ['1001_1_76']]);

        $printUrl = 'https://print.example.org/reading-room/' . self::RECORD_ID . ',1,76,,,,,';
        $this->assertEquals($printUrl, $response->getHeaderLine('Location'));
        $this->assertEquals([['label' => 'Print: Reading room', 'file_name' => $printUrl, 'count_pages' => 76, 'pid' => 2]], $this->getActionLog());
    }

    #[Test]
    public function showsMessageForUnknownPrinter(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/Controller/basket.csv');

        $response = $this->processBasketRequest('basket', ['basket_action' => 'print', 'printer' => '99', 'selected' => ['1001_5_5']]);

        $this->assertStringNotContainsString('example.org', $response->getHeaderLine('Location'));
        $this->assertEquals(['The selected entries could not be printed.'], $this->getMessages());
        $this->assertEquals([], $this->getActionLog());
    }

    /**
     * Process a request of an anonymous frontend user and persist the changes
     */
    private function processBasketRequest(string $action, array $arguments, string $templateHtml = '<html></html>', bool $mailerFails = false): ResponseInterface
    {
        // The flash messages are stored in the session of the frontend user.
        $frontendUser = $this->createMock(FrontendUserAuthentication::class);
        $frontendUser->method('getSession')->willReturn(UserSession::createNonFixated(self::SESSION_ID));
        $frontendUser->method('getUserId')->willReturn(null);
        $frontendUser->method('getSessionData')->willReturnCallback(fn (string $key) => $this->sessionData[$key] ?? null);
        $frontendUser->method('setAndSaveSessionData')->willReturnCallback(function (string $key, mixed $data): void {
            $this->sessionData[$key] = $data;
        });

        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (MailMessage $mail) use ($mailerFails): void {
            if ($mailerFails) {
                throw new TransportException('Connection refused');
            }
            $this->sentMails[] = $mail;
        });

        /** @var BasketController $controller */
        $controller = $this->setUpController(BasketController::class, self::$settings, $templateHtml);
        $controller->injectMailer($mailer);
        $request = $this->setUpTemplateRequest($action, [], $arguments)
            // The plugin name determines the queue of the flash messages
            ->withPluginName('Basket')
            ->withAttribute('frontend.user', $frontendUser)
            // Needed by the redirects to the main action
            ->withAttribute('normalizedParams', NormalizedParams::createFromServerParams(['HTTP_HOST' => 'localhost']));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $response = $controller->processRequest($request);

        $this->persistenceManager->persistAll();
        $this->persistenceManager->clearState();

        return $response;
    }

    /**
     * Get and remove the flash messages of the basket plugin.
     *
     * @return string[]
     */
    private function getMessages(): array
    {
        $queue = $this->get(FlashMessageService::class)->getMessageQueueByIdentifier('extbase.flashmessages.tx_dlf_basket');
        return array_map(fn (FlashMessage $message) => $message->getMessage(), $queue->getAllMessagesAndFlush());
    }

    /**
     * @return string|false the stored basket entries (JSON) or false if there is no basket
     */
    private function getStoredDocIds(): string|false
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('tx_dlf_basket')
            ->select(['doc_ids'], 'tx_dlf_basket', ['session_id' => self::SESSION_ID, 'pid' => self::$storagePid, 'deleted' => 0])
            ->fetchOne();
    }

    private function getStoredEntries(): array
    {
        return json_decode((string) $this->getStoredDocIds(), true) ?? [];
    }

    private function getActionLog(): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('tx_dlf_actionlog')
            ->select(['label', 'file_name', 'count_pages', 'pid'], 'tx_dlf_actionlog')
            ->fetchAllAssociative();
    }
}
