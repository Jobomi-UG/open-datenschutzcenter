<?php

namespace App\Tests\Unit\Config;

use Nucleos\DompdfBundle\Factory\DompdfFactory;
use Nucleos\DompdfBundle\Wrapper\DompdfWrapper;
use PHPUnit\Framework\TestCase;

/**
 * Guards that the bundle wrapper used by the report controllers still renders.
 */
class PdfRenderingTest extends TestCase
{
    public function testWrapperRendersTableWithInlineSvg(): void
    {
        $svg = base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><rect width="10" height="10"/></svg>');
        $html = '<table><tr><td>Verfahren ü</td><td><img src="data:image/svg+xml;base64,' . $svg . '"></td></tr></table>';

        $wrapper = new DompdfWrapper(new DompdfFactory(['fontCache' => sys_get_temp_dir()]));

        self::assertStringStartsWith('%PDF-', $wrapper->getPdf($html));
    }
}
