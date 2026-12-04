<?php

declare(strict_types=1);

namespace App\Site\Controller;

use AIC\Component\Contracts\Region;
use AIC\Component\Contracts\Regions;
use AIC\Controller\Application\PageDocuments;
use AIC\Controller\Contracts\Page;
use AIC\Controller\Contracts\PageResponse;
use AIC\Controller\Domain\PageRedirect;
use AIC\Form\Application\FormTokens;
use AIC\Http\Application\RequestInputs;
use App\Site\Service\ThemeSampleForms;
use App\Site\Service\ThemeSamples;
use App\Theme\Components\TopBar\TopBar;
use LogicException;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The style guide's forms, posted to `/theme`. The sample vehicle form is checked for real: what is wrong answers
 * the guide again as 422 with each field's error and the values kept, and a valid one goes back to the guide (303);
 * nothing is stored. The delete and sign-out samples go back to the guide.
 */
final readonly class ThemeGuidePost implements Page
{
    /**
     * @param RequestInputs    $requestInputs    Reads the request's values.
     * @param FormTokens       $formTokens       Issues the sample forms' guard fields.
     * @param PageDocuments    $pageDocuments    The theme's document around the page.
     * @param ThemeSamples     $themeSamples     The guide's content.
     * @param ThemeSampleForms $themeSampleForms Reads the posted vehicle form.
     */
    public function __construct(
        private RequestInputs $requestInputs,
        private FormTokens $formTokens,
        private PageDocuments $pageDocuments,
        private ThemeSamples $themeSamples,
        private ThemeSampleForms $themeSampleForms = new ThemeSampleForms(),
    ) {
    }

    /**
     * @param ServerRequestInterface $serverRequest The post.
     *
     * @throws LogicException When the page's regions do not fit the theme, or the request carries no session.
     *
     * @return PageResponse 303 to `/theme`, or the guide again as 422.
     */
    #[Override]
    public function page(ServerRequestInterface $serverRequest): PageResponse
    {
        $inputValues = $this->requestInputs->read($serverRequest);

        if ($inputValues->posted('intent') !== 'save') {
            return new PageRedirect('/theme');
        }

        $themeEntry = $this->themeSampleForms->posted($inputValues);
        $problems = $themeEntry->problems();

        if ($problems === []) {
            return new PageRedirect('/theme');
        }

        $content = $this->themeSamples->content($inputValues, $this->formTokens->guard($serverRequest), $themeEntry, $problems);

        return $this->pageDocuments->page(new Regions([
            new Region('header', [new TopBar('Theme')]),
            new Region('content', $content),
        ]), 422, 'Theme');
    }
}
