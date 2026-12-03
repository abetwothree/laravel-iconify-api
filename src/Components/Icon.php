<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelIconifyApi\Components;

use AbeTwoThree\LaravelIconifyApi\Icons\IconSvgRenderer;
use BackedEnum;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

class Icon extends Component
{
    /**
     * Takes the renderer and the icon name, as `prefix:name` or a string-backed enum.
     */
    public function __construct(
        protected IconSvgRenderer $renderer,
        public string|BackedEnum $name,
    ) {}

    /**
     * Render the icon as inline SVG through the package's icon view.
     *
     * Laravel compiles a string returned from this closure as a Blade template, so the SVG goes to a view
     * as an HtmlString instead, which prints it exactly as rendered.
     */
    public function render(): Closure
    {
        return function (array $data): View {
            /** @var ComponentAttributeBag $attributes */
            $attributes = $data['attributes'];
            /** @var array<string, mixed> $componentAttributes */
            $componentAttributes = $attributes->getAttributes();

            $svg = $this->renderer->render($this->name, $componentAttributes);

            return $this->view('iconify-api::icon', ['svg' => new HtmlString($svg)]);
        };
    }
}
