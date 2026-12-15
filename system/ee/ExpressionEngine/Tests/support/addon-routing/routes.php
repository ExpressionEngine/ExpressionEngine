<?php

namespace ExpressionEngine\Service\Addon {
    /**
     * Provide the loaded template parser for this isolated routing test.
     *
     * @return object
     */
    function ee()
    {
        return (object) ['TMPL' => new \stdClass()];
    }
}

namespace AddonRouteFixture\ControlPanel\Routes\Entries {
    class Edit extends \ExpressionEngine\Service\Addon\Controllers\Mcp\AbstractRoute
    {
        /**
         * Expose the ID received by the control-panel route.
         *
         * @param mixed $id The route argument.
         * @return $this
         */
        public function process($id = false)
        {
            return $this->setHeading((string) $id);
        }
    }
}

namespace AddonRouteFixture\Mcp {
    class Pages extends \AddonRouteFixture\ControlPanel\Routes\Entries\Edit {}
}

namespace AddonRouteFixture\Module\Tags {
    class Example extends \ExpressionEngine\Service\Addon\Controllers\Tag\AbstractRoute
    {
        /**
         * Identify the selected tag implementation.
         *
         * @return string
         */
        public function process()
        {
            return 'legacy tag';
        }
    }
}

namespace AddonRouteFixture\Tags {
    class Modern extends \AddonRouteFixture\Module\Tags\Example {}
}
