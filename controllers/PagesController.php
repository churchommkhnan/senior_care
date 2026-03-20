<?php
declare(strict_types=1);

final class PagesController extends BaseController
{
    public function about(): void
    {
        $this->render('pages/about_us', [
            'title' => 'About Us',
        ]);
    }

    public function safetyInfo(): void
    {
        $this->render('pages/safety', [
            'title' => 'Safety & Security',
        ]);
    }
}

