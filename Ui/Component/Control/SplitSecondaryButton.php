<?php

declare(strict_types=1);

namespace Nfourteen\ViewOnFrontend\Ui\Component\Control;

use Magento\Ui\Component\Control\SplitButton;

class SplitSecondaryButton extends SplitButton
{
    /**
     * @inheritdoc
     */
    protected function getTemplatePath()
    {
        return 'Nfourteen_ViewOnFrontend::control/button/split.phtml';
    }
}
