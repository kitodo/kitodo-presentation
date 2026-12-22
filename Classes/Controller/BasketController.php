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

use Kitodo\Dlf\Common\Helper;
use Kitodo\Dlf\Domain\Model\ActionLog;
use Kitodo\Dlf\Domain\Model\Basket;
use Kitodo\Dlf\Domain\Model\Mail;
use Kitodo\Dlf\Domain\Model\Printer;
use Kitodo\Dlf\Domain\Repository\ActionLogRepository;
use Kitodo\Dlf\Domain\Repository\MailRepository;
use Kitodo\Dlf\Domain\Repository\BasketRepository;
use Kitodo\Dlf\Domain\Repository\PrinterRepository;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Mime\Address;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Mail\MailMessage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MailUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;
use TYPO3\CMS\Core\Context\Context;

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
     * Read the plugin form arguments submitted via POST.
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
     * Different actions which depends on the chosen action (form)
     *
     * @access public
     *
     * @return ResponseInterface the response
     */
    public function basketAction(): ResponseInterface
    {
        $this->setStoragePid();

        $basket = $this->getBasketData();

        // action remove from basket
        if (($this->basketArguments['basket_action'] ?? '') === 'remove') {
            // remove entry from list
            if (isset($this->basketArguments['selected'])) {
                $basket = $this->removeFromBasket($this->basketArguments, $basket);
            }
        }
        // action remove from basket
        if (($this->basketArguments['basket_action'] ?? '') == 'download') {
            // open selected documents
            if (isset($this->basketArguments['selected'])) {
                $pdfUrl = $this->settings['pdfgenerate'];
                foreach ($this->basketArguments['selected'] as $docValue) {
                    if ($docValue['id']) {
                        $docData = $this->getDocumentData($docValue['id'], $docValue) ?: [];
                        $pdfUrl .= $docData['urlParams'] . $this->settings['pdfparamseparator'];
                        $this->redirectToUri($pdfUrl);
                    }
                }
            }
        }
        // action print from basket
        if ($this->basketArguments['print_action'] ?? false) {
            // open selected documents
            if (isset($this->basketArguments['selected'])) {
                $this->printDocument();
            }
        }
        // action send mail
        if ($this->basketArguments['mail_action'] ?? false) {
            if (isset($this->basketArguments['selected'])) {
                $this->sendMail();
            }
        }

        return $this->redirect('main');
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
            $basket = $this->addToBasket($this->basketArguments, $basket);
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

        $countDocs = 0;
        if ($basket->getDocIds()) {
            $countDocs = count(json_decode($basket->getDocIds(), true));
        }
        $this->view->assign('countDocs', $countDocs);

        $allMails = $this->mailRepository->findAll();

        $mailSelect = [];
        if (iterator_count($allMails) > 0) {
            $mailSelect[0] = htmlspecialchars(LocalizationUtility::translate('basket.chooseMail', 'dlf'));
            /** @var Mail $mail */
            foreach ($allMails as $mail) {
                $mailSelect[$mail->getUid()] = htmlspecialchars($mail->getName()) . ' (' . htmlspecialchars($mail->getMail()) . ')';
            }
            $this->view->assign('mailSelect', $mailSelect);
        }

        $allPrinter = $this->printerRepository->findAll();

        $printSelect = [];
        if (iterator_count($allPrinter) > 0) {
            $printSelect[0] = htmlspecialchars(LocalizationUtility::translate('basket.choosePrinter', 'dlf'));
            /** @var Printer $printer */
            foreach ($allPrinter as $printer) {
                $printSelect[$printer->getUid()] = htmlspecialchars($printer->getLabel());
            }
            $this->view->assign('printSelect', $printSelect);
        }

        $entries = [];
        if ($basket->getDocIds()) {
            // get each entry
            foreach (json_decode($basket->getDocIds()) as $value) {
                $entries[] = $this->getEntry($value);
            }
            $this->view->assign('entries', $entries);
        }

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
     * Return one basket entry
     *
     * @access protected
     *
     * @param object|bool|null $data DocumentData
     *
     * @return array<string,mixed> One basket entry
     */
    protected function getEntry(object|bool|null $data): array
    {
        if (is_object($data)) {
            $data = get_object_vars($data);

            $id = $data['id'];
            $startPage = $data['startpage'];
            $endPage = $data['endpage'];
            $startX = $data['startX'];
            $startY = $data['startY'];
            $endX = $data['endX'];
            $endY = $data['endY'];
            $rotation = $data['rotation'];

            $docData = $this->getDocumentData($id, $data);

            $entryKey = $this->getEntryKey($data);

            if ($docData !== false) {
                $entry = [
                    'BASKETDATA' => $docData,
                    'id' => $id,
                    'NUMBER' => $docData['record_id'],
                    'key' => $entryKey
                ];

                $entry['CONTROLS'] = [
                    'startpage' => $startPage,
                    'endpage' => $endPage,
                    'startX' => $startX,
                    'startY' => $startY,
                    'endX' => $endX,
                    'endY' => $endY,
                    'rotation' => $rotation,
                ];

                // return one entry
                return $entry;
            }
        }

        return [];
    }

    /**
     * Returns the download url configured in the basket
     *
     * @access protected
     *
     * @param string $id Document id
     * @param mixed[] $data DocumentData
     *
     * @return array<string,mixed>|false Download URL or false
     */
    protected function getDocumentData(string $id, array $data): array|false
    {
        // get document instance to load further information
        $this->loadDocument($id);
        if (isset($this->document)) {
            // replace url param placeholder
            $urlParams = $this->getUrlParams($data);

            $downloadUrl = $this->settings['pdfgenerate'] . $urlParams;

            $title = $this->document->getTitle();
            if (empty($title)) {
                $title = LocalizationUtility::translate('basket.noTitle', 'dlf') ?: '';
            }

            // Set page and cutout information
            $info = '';
            if ($data['startX'] != '' && $data['endX'] != '') {
                // cutout
                $info .= htmlspecialchars(LocalizationUtility::translate('basket.cutout', 'dlf')) . ' ';
            }
            if ($data['startpage'] == $data['endpage']) {
                // One page
                $info .= htmlspecialchars(LocalizationUtility::translate('basket.page', 'dlf')) . ' ' . $data['startpage'];
            } else {
                $info .= htmlspecialchars(LocalizationUtility::translate('basket.page', 'dlf')) . ' ' . $data['startpage'] . '-' . $data['endpage'];
            }
            $downloadLink = '<a href="' . $downloadUrl . '" target="_blank">' . htmlspecialchars($title) . '</a> (' . $info . ')';
            if ($data['startpage'] == $data['endpage']) {
                $pageNums = 1;
            } else {
                $pageNums = $data['endpage'] - $data['startpage'];
            }
            return [
                'downloadUrl' => $downloadUrl,
                'title' => $title,
                'info' => $info,
                'downloadLink' => $downloadLink,
                'pageNums' => $pageNums,
                'urlParams' => $urlParams,
                'record_id' => $this->document->getRecordId(),
            ];
        }
        return false;
    }

    /**
     * Get URL parameters by replacing placeholders.
     *
     * @param mixed[] $data
     *
     * @return string|string[]
     */
    private function getUrlParams(array $data): string|array
    {
        // replace url param placeholder
        $urlParams = str_replace("##page##", $data['page'] ?? '', $this->settings['pdfparams']);
        $urlParams = str_replace("##docId##", $this->document->getRecordId(), $urlParams);
        $urlParams = str_replace("##startpage##", $data['startpage'], $urlParams);
        if ($data['startpage'] != $data['endpage']) {
            $urlParams = str_replace("##endpage##", $data['endpage'] ?? '', $urlParams);
        } else {
            // remove parameter endpage
            $urlParams = str_replace(",##endpage##", '', $urlParams);
        }
        $urlParams = str_replace("##startx##", $data['startX']  ?? '', $urlParams);
        $urlParams = str_replace("##starty##", $data['startY']  ?? '', $urlParams);
        $urlParams = str_replace("##endx##", $data['endX']  ?? '', $urlParams);
        $urlParams = str_replace("##endy##", $data['endY']  ?? '', $urlParams);
        return str_replace("##rotation##", $data['rotation']  ?? '', $urlParams);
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
                $documentItem['endpage'] = $this->document->getCurrentDocument()->getTotalPages();
            }
            // a single page if no end page is given
            if ($documentItem['endpage'] === '' || $documentItem['endpage'] < $documentItem['startpage']) {
                $documentItem['endpage'] = $documentItem['startpage'];
            }
            $arrayKey = $this->getEntryKey($documentItem);
            // do not add more than one identical object
            if (!isset($items[$arrayKey])) {
                $items[$arrayKey] = $documentItem;

                $pdfGenerateUrl = $this->getPdfGenerationUrl($documentItem);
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
     * Returns the PDF generation URL.
     *
     * @access private
     *
     * @param mixed[] $documentItem document item
     *
     * @return string PDF URL
     */
    private function getPdfGenerationUrl(array $documentItem): string
    {
        $pdfParams = str_replace("##startpage##", $documentItem['startpage'], $this->settings['pdfparams']);
        $pdfParams = str_replace("##docId##", $this->document->getRecordId(), $pdfParams);
        $pdfParams = str_replace("##startx##", $documentItem['startX'], $pdfParams);
        $pdfParams = str_replace("##starty##", $documentItem['startY'], $pdfParams);
        $pdfParams = str_replace("##endx##", $documentItem['endX'], $pdfParams);
        $pdfParams = str_replace("##endy##", $documentItem['endY'], $pdfParams);
        $pdfParams = str_replace("##rotation##", $documentItem['rotation'], $pdfParams);
        if ($documentItem['startpage'] != $documentItem['endpage']) {
            $pdfParams = str_replace("##endpage##", $documentItem['endpage'], $pdfParams);
        } else {
            // remove parameter endpage
            $pdfParams = str_replace(",##endpage##", '', $pdfParams);
        }
        return $this->settings['pdfgenerate'] . $pdfParams;
    }

    /**
     * Removes selected documents from basket
     *
     * @access protected
     *
     * @param mixed[] $piVars plugin variables
     * @param Basket $basket basket object
     *
     * @return Basket basket
     */
    protected function removeFromBasket(array $piVars, Basket $basket): Basket
    {
        $items = $this->getBasketItems($basket);
        foreach ($piVars['selected'] as $value) {
            // Unchecked entries are submitted with an empty id (hidden field of the checkbox).
            if (is_array($value) && !empty($value['id'])) {
                unset($items[$this->getEntryKey($value)]);
            }
        }
        $update = '';
        if (!empty($items)) {
            $update = json_encode($items) ?: '';
        }

        $basket->setDocIds($update);
        if ($basket->getUid() !== null) {
            $this->basketRepository->update($basket);
        }

        return $basket;
    }

    /**
     * Send mail with pdf download url
     *
     * @access protected
     *
     * @return void
     */
    protected function sendMail(): void
    {
        // send mail
        $mailId = $this->basketArguments['mail_action'];

        /** @var Mail $mailObject */
        $mailObject = $this->mailRepository->findByUid((int) $mailId);

        $mailText = htmlspecialchars(LocalizationUtility::translate('basket.mailBody', 'dlf')) . "\n";
        $numberOfPages = 0;
        $pdfUrl = $this->settings['pdfdownload'];
        // prepare links
        foreach ($this->basketArguments['selected'] as $docValue) {
            if ($docValue['id']) {
                $explodeId = explode("_", $docValue['id']);
                $docData = $this->getDocumentData($explodeId[0], $docValue);
                if ($docData !== false) {
                    $pdfUrl .= $docData['urlParams'] . $this->settings['pdfparamseparator'];
                    $pages = (abs((int) $docValue['startpage'] - (int) $docValue['endpage']));
                    if ($pages === 0) {
                        $numberOfPages = $numberOfPages + 1;
                    } else {
                        $numberOfPages = $numberOfPages + $pages;
                    }
                }
            }
        }
        // Remove leading/tailing pdfparamseperator
        $pdfUrl = trim($pdfUrl, $this->settings['pdfparamseparator']);
        $mailBody = $mailText . $pdfUrl;
        // Get hook objects.
        $hookObjects = Helper::getHookObjects('Classes/Controller/BasketController.php');
        // Hook for getting a customized mail body.
        foreach ($hookObjects as $hookObj) {
            if (method_exists($hookObj, 'customizeMailBody')) {
                // TODO: check it, this method doesnt exist in hooks
                $mailBody = $hookObj->customizeMailBody($mailText, $pdfUrl);
            }
        }
        $from = MailUtility::getSystemFrom();
        // send mail
        $mail = GeneralUtility::makeInstance(MailMessage::class);
        // Prepare and send the message
        $mail
            // subject
            ->subject(LocalizationUtility::translate('basket.mailSubject', 'dlf'))
            // Set the From address with an associative array
            ->setFrom($from)
            // Set the To addresses with an associative array
            ->to(new Address($mailObject->getMail(), $mailObject->getName()))
            ->html($mailBody);

        $this->mailer->send($mail);

        // create entry for action log
        $newActionLog = GeneralUtility::makeInstance(ActionLog::class);
        $newActionLog->setFileName($pdfUrl);
        $newActionLog->setCountPages($numberOfPages);
        $newActionLog->setLabel('Mail: ' . $mailObject->getMail());

        if ($this->isUserLoggedIn()) {
            // internal user
            $newActionLog->setUserId($this->request->getAttribute('frontend.user')->user['uid']);
            $newActionLog->setName($this->request->getAttribute('frontend.user')->user['username']);
        } else {
            // external user
            $newActionLog->setUserId(0);
            $newActionLog->setName('n/a');
        }

        $this->actionLogRepository->add($newActionLog);
    }

    /**
     * Sends document information to an external printer (url)
     *
     * @access protected
     *
     * @return void
     */
    protected function printDocument(): void
    {
        $pdfUrl = $this->settings['pdfprint'];
        $numberOfPages = 0;
        foreach ($this->basketArguments['selected'] as $docId => $docValue) {
            if ($docValue['id']) {
                $docData = $this->getDocumentData($docValue['id'], $docValue);
                if ($docData !== false) {
                    $pdfUrl .= $docData['urlParams'] . $this->settings['pdfparamseparator'];
                    $numberOfPages += $docData['pageNums'];
                }
            }
        }
        // get printer data
        $printerId = $this->basketArguments['print_action'];

        // get id from db and send selected doc download link
        $printer = $this->printerRepository->findByUid($printerId);

        // printer is selected
        if ($printer) {
            $pdfUrl = $printer->getPrint();
            $numberOfPages = 0;
            foreach ($this->basketArguments['selected'] as $docId => $docValue) {
                if ($docValue['id']) {
                    $explodeId = explode("_", $docId);
                    $docData = $this->getDocumentData($explodeId[0], $docValue);
                    if ($docData !== false) {
                        $pdfUrl .= $docData['urlParams'] . $this->settings['pdfparamseparator'];
                        $numberOfPages += $docData['pageNums'];
                    }
                }
            }
            $pdfUrl = trim($pdfUrl, $this->settings['pdfparamseparator']);
        }

        $actionLog = GeneralUtility::makeInstance(ActionLog::class);
        // protocol
        $actionLog->setPid($this->settings['storagePid']);
        $actionLog->setFileName($pdfUrl);
        $actionLog->setCountPages($numberOfPages);

        if ($this->isUserLoggedIn()) {
            // internal user
            $actionLog->setUserId($this->request->getAttribute('frontend.user')->user['uid']);
            $actionLog->setName($this->request->getAttribute('frontend.user')->user['username']);
            $actionLog->setLabel('Print: ' . $printer->getLabel());
        } else {
            // external user
            $actionLog->setUserId(0);
            $actionLog->setName('n/a');
            $actionLog->setLabel('Print: ' . $printer->getLabel());
        }
        // add action to protocol
        $this->actionLogRepository->add($actionLog);

        $this->redirectToUri($pdfUrl);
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
