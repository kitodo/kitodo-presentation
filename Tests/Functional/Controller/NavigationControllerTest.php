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

use Kitodo\Dlf\Controller\NavigationController;
use Kitodo\Dlf\Domain\Model\PageSelectForm;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Property\PropertyMapper;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;
use TYPO3\TestingFramework\Core\SystemEnvironmentBuilder;

class NavigationControllerTest extends AbstractControllerTestCase
{
    private static array $databaseFixtures = [
        __DIR__ . '/../../Fixtures/Controller/documents.csv',
        __DIR__ . '/../../Fixtures/Controller/pages.csv',
        __DIR__ . '/../../Fixtures/Controller/solrcores.csv'
    ];

    public function setUp(): void
    {
        parent::setUp();
        $this->setUpData(self::$databaseFixtures);
    }

    #[Test]
    public function canMainAction()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'solrcore' => self::$solrCoreId,
        ];

        $templateHtml = '<html>
                pageSteps: {pageSteps}
                totalPages: {totalPages}
                pageOptions:<f:for each="{pageOptions}" as="entry">{entry},</f:for>
            </html>';
        $controller = $this->setUpController(NavigationController::class, $settings, $templateHtml);
        $request = $this->setUpRequest('main', [ 'tx_dlf' => [ 'id' => 1001 ] ]);
        $request = $request->withAttribute("frontend.user", new FrontendUserAuthentication());

        $response = $controller->processRequest($request);

        $response->getBody()->rewind();
        $actual = $response->getBody()->getContents();
        $expected = '<html>
                pageSteps: 5
                totalPages: 76
                pageOptions:[1] -  - ,[2] -  - ,[3] - 1,[4] - 2,[5] - 3,[6] - 4,[7] - 5,[8] - 6,[9] - 7,[10] - 8,[11] - 9,[12] - 10,[13] - 11,[14] - 12,[15] - 13,[16] - 14,[17] - 15,[18] - 16,[19] - 17,[20] - 18,[21] - 19,[22] - 20,[23] - 21,[24] - 22,[25] - 23,[26] - 24,[27] - 25,[28] - 26,[29] - 27,[30] - 28,[31] - 29,[32] - 30,[33] - 31,[34] - 32,[35] - 33,[36] - 34,[37] - 35,[38] - 36,[39] - 37,[40] - 38,[41] - 39,[42] - 40,[43] - 41,[44] - 42,[45] - 43,[46] - 44,[47] - 45,[48] - 46,[49] - 47,[50] - 48,[51] - 49,[52] - 50,[53] - 51,[54] - 52,[55] - 53,[56] - 54,[57] - 55,[58] - 56,[59] - 57,[60] - 58,[61] - 59,[62] - 60,[63] - 61,[64] - 62,[65] - 63,[66] - 64,[67] - 65,[68] - 66,[69] - 67,[70] - 68,[71] - 69,[72] - 70,[73] - 71,[74] - 72,[75] - 73,[76] - 74,
            </html>';
        $this->assertEquals($expected, $actual);
    }

    #[Test]
    public function canPageSelectAction()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'solrcore' => self::$solrCoreId,
        ];

        $pageSelectForm = new PageSelectForm();
        $pageSelectForm->setId(1);
        $pageSelectForm->setPage(2);
        $pageSelectForm->setDouble(false);

        $controller = $this->setUpController(NavigationController::class, $settings, '');
        $request = $this->setUpRequest('pageSelect', [], ['pageSelectForm' => $pageSelectForm]);
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $response = $controller->processRequest($request);
        $this->assertEquals(303, $response->getStatusCode());
    }

    #[Test]
    public function canPageSelectActionWithoutFormData()
    {
        $settings = [
            'storagePid' => self::$storagePid,
            'solrcore' => self::$solrCoreId,
        ];

        // Crawlers request the form's URL with GET: there are no form data,
        // only the parameters of the document the form belongs to.
        $controller = $this->setUpController(NavigationController::class, $settings, '');
        $request = $this->setUpRequest(
            'pageSelect',
            ['tx_dlf' => ['id' => 1001, 'page' => 3, 'double' => 0]]
        );
        $request = $request->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $response = $controller->processRequest($request);
        $this->assertEquals(303, $response->getStatusCode());
    }

    #[Test]
    public function canMapPageSelectFormWithUrlId()
    {
        $documentUrl = 'http://127.0.0.1:8093/sample_mets.xml';

        // Map the page-select form fields (as submitted by the f:form "object=" form) into a
        // PageSelectForm through ExtBase property mapping, using the default configuration. This
        // is the conversion that NavigationController::pageSelectAction() relies on to rebuild the
        // redirect. PageSelectForm::$id holds the document reference, which may be either a uid or
        // a URL, so it must be a string.
        $propertyMapper = GeneralUtility::makeInstance(PropertyMapper::class);
        $propertyMapper->resetMessages();
        $pageSelectForm = $propertyMapper->convert(
            ['id' => $documentUrl, 'page' => '3', 'double' => '0'],
            PageSelectForm::class
        );

        self::assertInstanceOf(PageSelectForm::class, $pageSelectForm, 'Form was not converted to a PageSelectForm');
        self::assertSame($documentUrl, $pageSelectForm->getId(), 'A URL document id must map to PageSelectForm::$id');
        self::assertSame(3, $pageSelectForm->getPage());
    }
}
