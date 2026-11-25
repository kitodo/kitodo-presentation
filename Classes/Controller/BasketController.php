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

namespace Kitodo\Dlf\Controller;

use Kitodo\Dlf\Domain\Model\ActionLog;
use Kitodo\Dlf\Domain\Model\Basket;
use Kitodo\Dlf\Domain\Model\Mail;
use Kitodo\Dlf\Domain\Model\Printer;
use Kitodo\Dlf\Domain\Repository\ActionLogRepository;
use Kitodo\Dlf\Domain\Repository\MailRepository;
use Kitodo\Dlf\Domain\Repository\BasketRepository;
use Kitodo\Dlf\Domain\Repository\PrinterRepository;
use Kitodo\Dlf\Event\BeforeBasketMailIsSentEvent;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\ExceptionInterface as MimeExceptionInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MailUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * Controller class for the plugin 'Basket'.
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
class BasketController extends AbstractController
{
    /**
     * @access protected
     * @var mixed[] The arguments of this plugin ('tx_dlf_basket' namespace, query string and request body)
     */
    protected array $basketArguments = [];

    /**
     * @access protected
     * @var BasketRepository
     */
    protected BasketRepository $basketRepository;

    /**
     * @access public
     *
     * @param BasketRepository $basketRepository
     *
     * @return void
     */
    public function injectBasketRepository(BasketRepository $basketRepository): void
    {
        $this->basketRepository = $basketRepository;
    }

    /**
     * @access protected
     * @var MailRepository
     */
    protected MailRepository $mailRepository;

    /**
     * @access public
     *
     * @param MailRepository $mailRepository
     *
     * @return void
     */
    public function injectMailRepository(MailRepository $mailRepository): void
    {
        $this->mailRepository = $mailRepository;
    }

    /**
     * @access protected
     * @var PrinterRepository
     */
    protected PrinterRepository $printerRepository;

    /**
     * @access public
     *
     * @param PrinterRepository $printerRepository
     *
     * @return void
     */
    public function injectPrinterRepository(PrinterRepository $printerRepository): void
    {
        $this->printerRepository = $printerRepository;
    }

    /**
     * @access protected
     * @var ActionLogRepository
     */
    protected ActionLogRepository $actionLogRepository;

    /**
     * @access public
     *
     * @param ActionLogRepository $actionLogRepository
     *
     * @return void
     */
    public function injectActionLogRepository(ActionLogRepository $actionLogRepository): void
    {
        $this->actionLogRepository = $actionLogRepository;
    }

    /**
     * @access protected
     * @var MailerInterface
     */
    protected MailerInterface $mailer;

    /**
     * @access public
     *
     * @param MailerInterface $mailer
     *
     * @return void
     */
    public function injectMailer(MailerInterface $mailer): void
    {
        $this->mailer = $mailer;
    }

    /**
     * Read the plugin arguments (query string and form data).
     *
     * @access protected
     *
     * @return void
     */
    protected function initializeAction(): void
    {
        $this->basketArguments = $this->request->getArguments();
    }

    /**
     * Run the operation of the clicked button (download, remove, mail or print) on the selected entries.
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function basketAction(): ResponseInterface
    {
        $this->setStoragePid();

        $basket = $this->getBasketData();
        $items = $this->getSelectedItems($basket);
        if (empty($items)) {
            $this->addMessage('basket.message.noSelection', ContextualFeedbackSeverity::WARNING);
            return $this->redirect('main');
        }

        switch ($this->basketArguments['basket_action'] ?? '') {
            case 'download':
                return $this->downloadItems($items);
            case 'remove':
                $this->removeFromBasket(array_keys($items), $basket);
                return $this->redirect('main');
            case 'mail':
                $this->sendMail($items);
                return $this->redirect('main');
            case 'print':
                return $this->printItems($items);
            default:
                $this->addMessage('basket.message.unknownAction', ContextualFeedbackSeverity::ERROR);
                return $this->redirect('main');
        }
    }

    /**
     * Add documents to the basket
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function addAction(): ResponseInterface
    {
        $this->setStoragePid();

        $basket = $this->getBasketData();

        if (
            !empty($this->basketArguments['id'])
            && !empty($this->basketArguments['addToBasket'])
        ) {
            $this->addToBasket($this->basketArguments, $basket);
        }

        return $this->redirect('main');
    }

    /**
     * The main method of the plugin
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function mainAction(): ResponseInterface
    {
        $this->setStoragePid();

        $basket = $this->getBasketData();
        $items = $this->getBasketItems($basket);
        $this->view->assign('countDocs', count($items));

        $mailSelect = [0 => LocalizationUtility::translate('basket.chooseMail', 'dlf')];
        /** @var Mail $mail */
        foreach ($this->mailRepository->findAll() as $mail) {
            $mailSelect[$mail->getUid()] = $mail->getName() . ' (' . $mail->getMail() . ')';
        }
        $this->view->assign('mailSelect', $mailSelect);

        $printSelect = [0 => LocalizationUtility::translate('basket.defaultPrinter', 'dlf')];
        /** @var Printer $printer */
        foreach ($this->printerRepository->findAll() as $printer) {
            $printSelect[$printer->getUid()] = $printer->getLabel();
        }
        $this->view->assign('printSelect', $printSelect);

        $entries = [];
        foreach ($items as $key => $item) {
            $docData = $this->getDocumentData((string) $item['id'], $item);
            if ($docData !== false) {
                $entries[] = ['key' => $key, 'BASKETDATA' => $docData];
            }
        }
        $this->view->assign('entries', $entries);

        return $this->htmlResponse();
    }

    /**
     * The basket data from user session.
     *
     * @access protected
     *
     * @return Basket The found data from user session.
     */
    protected function getBasketData(): Basket
    {
        $this->basketRepository->useStoragePid($this->settings['storagePid']);

        // get user session
        $feUser = $this->request->getAttribute('frontend.user');
        $userSession = $feUser->getSession();

        // Checking if a user is logged in
        $userIsLoggedIn = $this->isUserLoggedIn();

        if ($userIsLoggedIn) {
            $basket = $this->basketRepository->findOneBy(['feUserId' => (int) $feUser->getUserId()]);
        } else {
            $userSession->set('ses', 'tx_dlf_basket', '');
            $userSession->dataWasUpdated();
            $feUser->storeSessionData();

            $basket = $this->basketRepository->findOneBy(['sessionId' => $userSession->getIdentifier()]);
        }

        // session does not exist
        if ($basket === null) {
            // create new basket in db
            $basket = GeneralUtility::makeInstance(Basket::class);
            $basket->setPid(max(0, (int) $this->settings['storagePid']));
            $basket->setSessionId($userSession->getIdentifier());
            $basket->setFeUserId($userIsLoggedIn ? $feUser->getUserId() : 0);
        }

        return $basket;
    }

    /**
     * Get the title, page information and URL parameters of a basket entry.
     *
     * @access protected
     *
     * @param string $id Document id
     * @param mixed[] $data Basket entry
     *
     * @return array<string,mixed>|false Entry data or false if the document cannot be loaded
     */
    protected function getDocumentData(string $id, array $data): array|false
    {
        // get document instance to load further information
        $this->loadDocument($id);
        if (!isset($this->document)) {
            return false;
        }

        $urlParams = $this->getUrlParams($data);

        $title = $this->document->getTitle();
        if (empty($title)) {
            $title = LocalizationUtility::translate('basket.noTitle', 'dlf') ?: '';
        }

        // Set page and cutout information
        $info = '';
        if (($data['startX'] ?? '') !== '' && ($data['endX'] ?? '') !== '') {
            $info .= LocalizationUtility::translate('basket.cutout', 'dlf') . ' ';
        }
        $info .= LocalizationUtility::translate('basket.page', 'dlf') . ' ' . $data['startpage'];
        if ($data['startpage'] != $data['endpage']) {
            $info .= '-' . $data['endpage'];
        }

        return [
            'downloadUrl' => $this->settings['pdfgenerate'] . $urlParams,
            'title' => $title,
            'info' => $info,
            'pageNums' => $this->getPageCount($data),
            'urlParams' => $urlParams,
            'record_id' => $this->document->getRecordId(),
        ];
    }

    /**
     * Get the URL parameters of a basket entry for the PDF service by replacing the placeholders of the setting
     * "pdfparams" with the values of the entry and the record ID of the loaded document.
     *
     * @access private
     *
     * @param mixed[] $data Basket entry
     *
     * @return string
     */
    private function getUrlParams(array $data): string
    {
        $urlParams = (string) $this->settings['pdfparams'];
        if ($data['startpage'] == $data['endpage']) {
            // The end page is omitted for a single page.
            $urlParams = str_replace(',##endpage##', '', $urlParams);
        }
        return str_replace(
            ['##page##', '##docId##', '##startpage##', '##endpage##', '##startx##', '##starty##', '##endx##', '##endy##', '##rotation##'],
            [
                (string) ($data['page'] ?? ''),
                $this->document->getRecordId(),
                (string) $data['startpage'],
                (string) ($data['endpage'] ?? ''),
                (string) ($data['startX'] ?? ''),
                (string) ($data['startY'] ?? ''),
                (string) ($data['endX'] ?? ''),
                (string) ($data['endY'] ?? ''),
                (string) ($data['rotation'] ?? ''),
            ],
            $urlParams
        );
    }

    /**
     * Get the number of pages of a basket entry.
     *
     * @access private
     *
     * @param mixed[] $data Basket entry
     *
     * @return int
     */
    private function getPageCount(array $data): int
    {
        $startPage = (int) $data['startpage'];
        $endPage = max($startPage, (int) ($data['endpage'] ?? 0));
        return $endPage - $startPage + 1;
    }

    /**
     * Adds documents to the basket and includes JS
     *
     * @access protected
     *
     * @param mixed[] $piVars piVars
     * @param Basket $basket basket object
     *
     * @return Basket|null Basket data
     */
    protected function addToBasket(array $piVars, Basket $basket): ?Basket
    {
        $output = '';

        if (!$piVars['startpage']) {
            $page = 0;
        } else {
            $page = (int) $piVars['startpage'];
        }
        if ($page != null || $piVars['addToBasket'] == 'list') {
            $documentItem = [
                'id' => $piVars['id'],
                'startpage' => (int) $piVars['startpage'],
                'endpage' => !isset($piVars['endpage']) || $piVars['endpage'] === "" ? "" : (int) $piVars['endpage'],
                'startX' => !isset($piVars['startX']) || $piVars['startX'] === "" ? "" : (int) $piVars['startX'],
                'startY' => !isset($piVars['startY']) || $piVars['startY'] === "" ? "" : (int) $piVars['startY'],
                'endX' => !isset($piVars['endX']) || $piVars['endX'] === "" ? "" : (int) $piVars['endX'],
                'endY' => !isset($piVars['endY']) || $piVars['endY'] === "" ? "" : (int) $piVars['endY'],
                'rotation' => !isset($piVars['rotation']) || $piVars['rotation'] === "" ? "" : (int) $piVars['rotation']
            ];

            // update basket
            $items = $this->getBasketItems($basket);
            // get document instance to load further information
            $this->loadDocument($documentItem['id']);
            if ($this->isDocMissing()) {
                // Quit without doing anything if required variables are not set.
                return null;
            }
            // set endpage for toc and subentry based on logid
            if (($piVars['addToBasket'] == 'subentry') or ($piVars['addToBasket'] == 'toc')) {
                $smLinks = $this->document->getCurrentDocument()->smLinks;
                $pageCounter = count($smLinks['l2p'][$piVars['logId'] ?? ''] ?? []);
                if ($pageCounter > 0) {
                    $documentItem['endpage'] = ($documentItem['startpage'] + $pageCounter) - 1;
                }
            }
            // add whole document
            if ($piVars['addToBasket'] == 'list') {
                $documentItem['endpage'] = $this->document->getCurrentDocument()->numPages;
            }
            // a single page if no end page is given
            if ($documentItem['endpage'] === '' || $documentItem['endpage'] < $documentItem['startpage']) {
                $documentItem['endpage'] = $documentItem['startpage'];
            }
            $arrayKey = $this->getEntryKey($documentItem);
            // do not add more than one identical object
            if (!isset($items[$arrayKey])) {
                $items[$arrayKey] = $documentItem;

                $pdfGenerateUrl = $this->settings['pdfgenerate'] . $this->getUrlParams($documentItem);
                if (!empty($this->settings['pregeneration'])) {
                    // send ajax request to webapp
                    $output .= '
     <script>
      $(document).ready(function(){
       $.ajax({
         url: "' . $pdfGenerateUrl . '",
       }).done(function() {
       });
      });
     </script>';
                }
            }

            $basket->setDocIds(json_encode($items) ?: null);
            if ($basket->getUid() === null) {
                $this->basketRepository->add($basket);
            } else {
                $this->basketRepository->update($basket);
            }
        }
        $this->view->assign('pregenerateJs', $output);

        return $basket;
    }

    /**
     * Removes entries from the basket
     *
     * @access protected
     *
     * @param string[] $keys Keys of the entries to remove
     * @param Basket $basket basket object
     *
     * @return Basket basket
     */
    protected function removeFromBasket(array $keys, Basket $basket): Basket
    {
        $items = $this->getBasketItems($basket);
        foreach ($keys as $key) {
            unset($items[$key]);
        }
        $basket->setDocIds(empty($items) ? '' : (json_encode($items) ?: ''));
        if ($basket->getUid() !== null) {
            $this->basketRepository->update($basket);
        }

        return $basket;
    }

    /**
     * Redirect to the PDF of the given entries.
     *
     * @access protected
     *
     * @param array<string,mixed[]> $items Basket entries
     *
     * @return ResponseInterface
     */
    protected function downloadItems(array $items): ResponseInterface
    {
        $pdfData = $this->getPdfData($items);
        if (empty($this->settings['pdfgenerate']) || $pdfData === null) {
            $this->addMessage('basket.message.downloadFailed', ContextualFeedbackSeverity::ERROR);
            return $this->redirect('main');
        }
        return $this->redirectToUri($this->settings['pdfgenerate'] . $pdfData['urlParams']);
    }

    /**
     * Send a mail with the link to the PDF of the given entries to the selected recipient.
     *
     * @access protected
     *
     * @param array<string,mixed[]> $items Basket entries
     *
     * @return void
     */
    protected function sendMail(array $items): void
    {
        /** @var Mail|null $recipient */
        $recipient = $this->mailRepository->findByUid((int) ($this->basketArguments['mail'] ?? 0));
        if ($recipient === null) {
            $this->addMessage('basket.message.noRecipient', ContextualFeedbackSeverity::WARNING);
            return;
        }
        $pdfData = $this->getPdfData($items);
        if (empty($this->settings['pdfdownload']) || $pdfData === null) {
            $this->addMessage('basket.message.mailFailed', ContextualFeedbackSeverity::ERROR);
            return;
        }
        $pdfUrl = $this->settings['pdfdownload'] . $pdfData['urlParams'];

        $introduction = LocalizationUtility::translate('basket.mailBody', 'dlf');
        $text = $introduction . "\n\n";
        $html = '<p>' . htmlspecialchars($introduction) . '</p><ul>';
        foreach ($pdfData['entries'] as $entry) {
            $text .= '- ' . $entry['title'] . ' (' . $entry['info'] . ")\n";
            $html .= '<li>' . htmlspecialchars($entry['title']) . ' (' . htmlspecialchars($entry['info']) . ')</li>';
        }
        $text .= "\n" . $pdfUrl . "\n";
        $html .= '</ul><p><a href="' . htmlspecialchars($pdfUrl) . '">' . htmlspecialchars($pdfUrl) . '</a></p>';

        try {
            $mail = GeneralUtility::makeInstance(MailMessage::class);
            $mail
                ->subject(LocalizationUtility::translate('basket.mailSubject', 'dlf'))
                ->from(...$this->getSender())
                ->to(new Address($recipient->getMail(), $recipient->getName()))
                ->text($text)
                ->html($html);
            $this->eventDispatcher->dispatch(new BeforeBasketMailIsSentEvent($mail, $recipient, $pdfUrl, $pdfData['entries']));
            $this->mailer->send($mail);
        } catch (TransportExceptionInterface | MimeExceptionInterface $e) {
            $this->logger->error('Basket mail to "' . $recipient->getMail() . '" could not be sent: ' . $e->getMessage());
            $this->addMessage('basket.message.mailFailed', ContextualFeedbackSeverity::ERROR);
            return;
        }

        $this->logAction('Mail: ' . $recipient->getMail(), $pdfUrl, $pdfData['pageCount']);
        $this->addMessage('basket.message.mailSent', ContextualFeedbackSeverity::OK, [$recipient->getMail()]);
    }

    /**
     * Redirect to the print service of the selected printer, or of the plugin setting "pdfprint" if no printer is
     * selected, with the given entries.
     *
     * @access protected
     *
     * @param array<string,mixed[]> $items Basket entries
     *
     * @return ResponseInterface
     */
    protected function printItems(array $items): ResponseInterface
    {
        $printerUid = (int) ($this->basketArguments['printer'] ?? 0);
        $printer = null;
        if ($printerUid > 0) {
            /** @var Printer|null $printer */
            $printer = $this->printerRepository->findByUid($printerUid);
            if ($printer === null) {
                $this->addMessage('basket.message.printFailed', ContextualFeedbackSeverity::ERROR);
                return $this->redirect('main');
            }
        }
        $printUrl = $printer !== null ? $printer->getPrint() : (string) ($this->settings['pdfprint'] ?? '');
        $pdfData = $this->getPdfData($items);
        if ($printUrl === '' || $pdfData === null) {
            $this->addMessage('basket.message.printFailed', ContextualFeedbackSeverity::ERROR);
            return $this->redirect('main');
        }
        $printUrl .= $pdfData['urlParams'];

        $this->logAction('Print: ' . ($printer !== null ? $printer->getLabel() : 'default'), $printUrl, $pdfData['pageCount']);
        return $this->redirectToUri($printUrl);
    }

    /**
     * Get the data needed for the PDF of the given entries.
     *
     * @access private
     *
     * @param array<string,mixed[]> $items Basket entries
     *
     * @return array{urlParams: string, pageCount: int, entries: array<int, array{title: string, info: string}>}|null
     *         The URL parameters of all entries, the number of pages and the title and page information of the
     *         entries, or null if no document of the entries can be loaded
     */
    private function getPdfData(array $items): ?array
    {
        $urlParams = [];
        $pageCount = 0;
        $entries = [];
        foreach ($items as $item) {
            $docData = $this->getDocumentData((string) $item['id'], $item);
            if ($docData === false) {
                continue;
            }
            $urlParams[] = $docData['urlParams'];
            $pageCount += $docData['pageNums'];
            $entries[] = ['title' => $docData['title'], 'info' => $docData['info']];
        }
        if (empty($urlParams)) {
            return null;
        }
        return [
            'urlParams' => implode((string) $this->settings['pdfparamseparator'], $urlParams),
            'pageCount' => $pageCount,
            'entries' => $entries,
        ];
    }

    /**
     * Get the sender of the basket mails: the default sender of the TYPO3 installation.
     *
     * @access private
     *
     * @return Address[]
     */
    private function getSender(): array
    {
        $from = MailUtility::getSystemFrom() ?? [];
        $senders = [];
        foreach ($from as $key => $value) {
            $senders[] = is_int($key) ? new Address($value) : new Address($key, $value);
        }
        return $senders;
    }

    /**
     * Add an entry to the action log.
     *
     * @access private
     *
     * @param string $label
     * @param string $fileName URL of the PDF or print service
     * @param int $countPages
     *
     * @return void
     */
    private function logAction(string $label, string $fileName, int $countPages): void
    {
        $actionLog = GeneralUtility::makeInstance(ActionLog::class);
        $actionLog->setPid(max(0, (int) $this->settings['storagePid']));
        $actionLog->setLabel($label);
        $actionLog->setFileName($fileName);
        $actionLog->setCountPages($countPages);
        if ($this->isUserLoggedIn()) {
            $user = $this->request->getAttribute('frontend.user')->user;
            $actionLog->setUserId((int) $user['uid']);
            $actionLog->setName((string) $user['username']);
        } else {
            $actionLog->setUserId(0);
            $actionLog->setName('n/a');
        }
        $this->actionLogRepository->add($actionLog);
    }

    /**
     * Add a flash message shown on the basket page.
     *
     * @access private
     *
     * @param string $key Key of the message in the language file
     * @param ContextualFeedbackSeverity $severity
     * @param mixed[] $arguments Arguments of the message
     *
     * @return void
     */
    private function addMessage(string $key, ContextualFeedbackSeverity $severity, array $arguments = []): void
    {
        $this->addFlashMessage(LocalizationUtility::translate($key, 'dlf', $arguments) ?? $key, '', $severity);
    }

    /**
     * Get the entries stored in the basket.
     *
     * @access private
     *
     * @param Basket $basket basket object
     *
     * @return array<string,mixed[]> basket entries indexed by entry key
     */
    private function getBasketItems(Basket $basket): array
    {
        $items = json_decode($basket->getDocIds() ?? '', true);
        return is_array($items) ? $items : [];
    }

    /**
     * Get the stored entries selected in the form. Only the keys of the entries are submitted, so that the values
     * of an entry (pages, cutout) are always taken from the basket.
     *
     * @access private
     *
     * @param Basket $basket basket object
     *
     * @return array<string,mixed[]> selected basket entries indexed by entry key
     */
    private function getSelectedItems(Basket $basket): array
    {
        $selected = $this->basketArguments['selected'] ?? [];
        if (!is_array($selected)) {
            return [];
        }
        $keys = array_filter($selected, fn ($key) => is_string($key) && $key !== '');
        return array_intersect_key($this->getBasketItems($basket), array_flip($keys));
    }

    /**
     * Build the key identifying a basket entry (document, page range and optional cutout).
     *
     * The same key is used to store, render and remove an entry, so that identical
     * entries are only added once.
     *
     * @access private
     *
     * @param mixed[] $item basket entry or submitted entry data
     *
     * @return string the entry key
     */
    private function getEntryKey(array $item): string
    {
        $startPage = (int) ($item['startpage'] ?? 0);
        $endPage = (int) ($item['endpage'] ?? 0) ?: $startPage;
        $key = ($item['id'] ?? '') . '_' . $startPage . '_' . $endPage;
        if (!empty($item['startX'])) {
            $key .= '_' . $item['startX'];
        }
        if (!empty($item['endX'])) {
            $key .= '_' . $item['endX'];
        }
        return $key;
    }

    /**
     * Return true if the user is logged in.
     *
     * @access protected
     *
     * @return bool whether the user is logged in
     */
    protected function isUserLoggedIn(): bool
    {
        $context = GeneralUtility::makeInstance(Context::class);
        return $context->getPropertyFromAspect('frontend.user', 'isLoggedIn');
    }

    /**
     * Set storage pid for repositories.
     *
     * @access private
     *
     * @return void
     */
    private function setStoragePid(): void
    {
        $this->actionLogRepository->useStoragePid($this->settings['storagePid']);
        $this->basketRepository->useStoragePid($this->settings['storagePid']);
        $this->mailRepository->useStoragePid($this->settings['storagePid']);
        $this->printerRepository->useStoragePid($this->settings['storagePid']);
    }
}
