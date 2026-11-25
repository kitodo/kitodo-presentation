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

namespace Kitodo\Dlf\Event;

use Kitodo\Dlf\Domain\Model\Mail;
use TYPO3\CMS\Core\Mail\MailMessage;

/**
 * Event dispatched by the basket plugin before the mail with the selected entries is sent.
 *
 * Listeners can modify the mail, e.g. its subject, text and HTML body, sender or additional recipients.
 *
 * Example of a listener in your own extension, which changes the subject and adds a copy for the library:
 *
 * ```php
 * use Kitodo\Dlf\Event\BeforeBasketMailIsSentEvent;
 * use TYPO3\CMS\Core\Attribute\AsEventListener;
 *
 * final class CustomizeBasketMail
 * {
 *     #[AsEventListener]
 *     public function __invoke(BeforeBasketMailIsSentEvent $event): void
 *     {
 *         $mail = $event->getMail();
 *         $mail->subject('Your documents from the Example Library');
 *         $mail->bcc('copies@library.example.org');
 *         $mail->text($mail->getTextBody() . "\n\nYour Example Library");
 *     }
 * }
 * ```
 *
 * @package TYPO3
 * @subpackage dlf
 *
 * @access public
 */
final class BeforeBasketMailIsSentEvent
{
    /**
     * Constructor
     *
     * @access public
     *
     * @param MailMessage $mail The mail to be sent
     * @param Mail $recipient The selected recipient record
     * @param string $pdfUrl URL of the PDF containing the selected entries
     * @param array<int, array{title: string, info: string}> $entries Title and page information of the selected entries
     */
    public function __construct(
        private readonly MailMessage $mail,
        private readonly Mail $recipient,
        private readonly string $pdfUrl,
        private readonly array $entries
    ) {
    }

    /**
     * Get the mail to be sent, which can be modified.
     *
     * @access public
     *
     * @return MailMessage
     */
    public function getMail(): MailMessage
    {
        return $this->mail;
    }

    /**
     * Get the selected recipient record.
     *
     * @access public
     *
     * @return Mail
     */
    public function getRecipient(): Mail
    {
        return $this->recipient;
    }

    /**
     * Get the URL of the PDF containing the selected entries.
     *
     * @access public
     *
     * @return string
     */
    public function getPdfUrl(): string
    {
        return $this->pdfUrl;
    }

    /**
     * Get the title and page information of the selected entries.
     *
     * @access public
     *
     * @return array<int, array{title: string, info: string}>
     */
    public function getEntries(): array
    {
        return $this->entries;
    }
}
