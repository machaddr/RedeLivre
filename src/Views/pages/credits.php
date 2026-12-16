<?php
use RedeLivre\Support\Ui;

$sections = [
    'art' => ['star', 'credits.art'], 'server' => ['world', 'credits.server'],
    'android' => ['connect', 'Android'], 'tools' => ['cog', 'credits.tools'],
];
?>
<div class="about-layout">
    <article class="board about">
        <header class="board-bar"><h1><?= Ui::silk('star') ?><?= e(__('about.credits')) ?></h1></header>
        <div class="about-body">
            <h2 class="about-lead"><?= e(__('credits.core')) ?></h2>
            <p><?= e(__('credits.open')) ?></p>
            <section id="art">
                <h2><?= e(__('credits.art')) ?></h2>
                <ul>
                    <li><a href="https://github.com/legacy-icons/famfamfam-silk">Silk icons</a> © Mark James · <a href="https://creativecommons.org/licenses/by/2.5/">CC BY 2.5</a></li>
                    <li><a href="https://phosphoricons.com/">Phosphor Icons</a> · <a href="/assets/icons/LICENSE">MIT</a></li>
                    <li><a href="https://github.com/adobe-fonts/source-sans">Source Sans 3</a> · Adobe · <a href="/assets/fonts/LICENSE">OFL</a></li>
                    <li><a href="https://fonts.google.com/icons">Material Icons</a> · Google · Apache 2.0</li>
                </ul>
                <p><?= e(__('credits.coast')) ?></p>
            </section>
            <section id="server">
                <h2><?= e(__('credits.server')) ?></h2>
                <p><?= e(__('credits.web')) ?></p>
                <p><a href="https://parsedown.org/">Parsedown <?= e(\RedeLivre\Support\Parsedown::version) ?></a> · Emanuil Rusev · MIT</p>
                <p><a href="https://highlightjs.org/">Highlight.js 11.13.0</a> · <a href="/assets/highlight/11.13.0/LICENSE">BSD 3-Clause</a></p>
                <p><a href="https://mozilla.github.io/pdf.js/">PDF.js 6.5.438</a> · Mozilla · <a href="/assets/pdfjs/6.5.438/LICENSE">Apache 2.0</a> · <a href="/assets/pdfjs/6.5.438/cmaps/LICENSE">CMaps</a> · <a href="/assets/pdfjs/6.5.438/standard_fonts/LICENSE_FOXIT">Foxit</a> · <a href="/assets/pdfjs/6.5.438/standard_fonts/LICENSE_LIBERATION">Liberation</a></p>
                <p><b><?= e(__('credits.runtime')) ?></b> · PHP · PDO MySQL · GD · OpenSSL · Fileinfo · Intl · Mbstring · DOM · OPcache · MySQL · Apache HTTP Server / Nginx</p>
                <details class="credits-list">
                    <summary>Composer · <?= e(__('credits.catalog')) ?> (<?= count($packages) ?>)</summary>
                    <ul>
                        <?php foreach ($packages as $package): ?>
                            <li>
                                <a href="https://packagist.org/packages/<?= e($package['name']) ?>"><?= e($package['name']) ?></a>
                                <?= e($package['version']) ?> · <?= e(implode(', ', $package['license'])) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            </section>
            <section id="android">
                <h2>Android</h2>
                <p><?= e(__('credits.phone')) ?></p>
                <p><a href="https://android.googlesource.com/platform/frameworks/support/+/8a05a22af450d589ef911d772a001a49dcb05b71/graphics/graphics-path/">AndroidX graphics-path 1.0.1</a> · <?= e(__('credits.graphics')) ?></p>
                <details class="credits-list">
                    <summary>Android · <?= e(__('credits.catalog')) ?> (<?= count($android) ?>)</summary>
                    <ul>
                        <?php foreach ($android as $artifact): ?>
                            <li><?= e($artifact) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            </section>
            <section id="tools">
                <h2><?= e(__('credits.tools')) ?></h2>
                <p>Composer · Bash · PowerShell · Python · Playwright · Android Studio · JDK 17 · Gradle · Android Gradle Plugin · Android SDK / NDK · CMake · Ninja · Kotlin · KSP · Compose Compiler · Dagger Hilt · Room · JUnit · Espresso · AndroidX Test</p>
            </section>
        </div>
    </article>
    <aside class="directory-side">
        <nav class="board about-nav">
            <header class="board-bar"><h2><?= Ui::silk('book_open') ?><?= e(__('about.index')) ?></h2></header>
            <?php foreach ($sections as $id => [$icon, $label]): ?>
                <a href="#<?= e($id) ?>"><?= Ui::silk($icon) ?><?= e(__($label)) ?></a>
            <?php endforeach; ?>
            <a href="/about"><?= Ui::silk('information') ?><?= e(__('nav.about')) ?></a>
        </nav>
    </aside>
</div>
