<?php

function platform_render_generate_fragment(string $tab = ''): string
{
    platform_asset('css', 'components/generate/assets/css/generate.css');
    platform_asset('js', 'components/generate/assets/js/generate.js');
    platform_asset('js', 'components/generate/assets/js/generate-resumes.js');
    platform_asset('js', 'components/generate/assets/js/generate-project.js');

    $tabs = array_keys(platform_menu()['generate']['children']);
    $tab = in_array($tab, $tabs, true) ? $tab : 'translate';

    $icon = static function (string $name) {
        return PlatformSvg::render(['name' => $name, 'size' => 16]);
    };

    $cards = [];
    foreach (platform_menu()['generate']['children'] as $childKey => $child) {
        $cards[] = [
            'title'  => $child['label'],
            'desc'   => $child['desc'] ?? '',
            'icon'   => $child['icon'],
            'url'    => $child['url'],
            'active' => $tab === $childKey,
        ];
    }

    $visible = static function (string $panel) use ($tab): string {
        return $tab === $panel ? '' : ' style="display:none"';
    };

    ob_start();
    ?>
    <div class="platform-admin-page" data-generate-root data-generate-tab="<?php echo htmlspecialchars($tab, ENT_QUOTES, 'UTF-8'); ?>">
        <div class="platform-page-heading">
            <h2 class="platform-title">Generate</h2>
            <p class="platform-description">Generate site artifacts from content data.</p>
        </div>

        <?php echo platform_render_cards($cards); ?>

        <section class="platform-generate-panel" data-generate-panel-project<?php echo $visible('project'); ?>>
            <div class="platform-card" data-project-root>
                <div class="platform-card-header">
                    <h2 class="platform-card-title">Project from a website</h2>
                </div>
                <p class="platform-description"><strong>1.</strong> Analyze finds the pages, logo, colours and technologies and ranks your projects as templates. <strong>2.</strong> Choose the pages, then capture (headless Edge / Chrome) or upload your own screenshots; they are saved in <code>img/projects/&lt;slug&gt;/</code> (desktop 1920px full page, phone 420×1000, home cover 1280×720, logo max 300×300). <strong>3.</strong> Review the images, then Create: the project is added from the template with <code>render: false</code>, its thumbnail is built, the new texts are translated and the editor opens.</p>
                <div class="platform-project-extension" data-project-extension>
                    <span class="platform-project-badge" data-project-ext-badge>Chrome extension: checking…</span>
                    <span class="platform-hint">Sites that block automated browsers are captured in your own Chrome through the <strong>Portfolio CMS Capture</strong> extension.</span>
                    <button class="platform-button platform-button-sm" type="button" data-project-action="ext-setup"><?php echo $icon('add'); ?>Install in Chrome</button>
                </div>
                <ol class="platform-project-ext-steps" data-project-ext-steps hidden>
                    <li>In the <code>chrome://extensions</code> tab that just opened, turn on <strong>Developer mode</strong> (top right).</li>
                    <li>Click <strong>Load unpacked</strong> and choose the folder <code data-project-ext-path>dev\platform\tools\browser-extension</code> (opened in Explorer, path copied, paste it with Ctrl+V).</li>
                    <li>Come back here: the badge turns green by itself.</li>
                </ol>
                <details class="platform-project-settings" data-project-settings>
                    <summary>Capture settings <span class="platform-hint">(saved for every project, changes are saved at once)</span> <span class="platform-status" data-project-settings-status></span></summary>
                    <div class="platform-project-settings-grid">
                        <fieldset><legend>Desktop · first photo (home)</legend>
                            <label>Width <input class="platform-input" type="number" data-setting="cover.width"></label>
                            <label>Height <input class="platform-input" type="number" data-setting="cover.height"></label>
                        </fieldset>
                        <fieldset><legend>Desktop · other photos (full page)</legend>
                            <label>Width <input class="platform-input" type="number" data-setting="desktop.width"></label>
                            <label>Max height <input class="platform-input" type="number" data-setting="desktop.max_height"></label>
                        </fieldset>
                        <fieldset><legend>Phone · first photo (home)</legend>
                            <label>Width <input class="platform-input" type="number" data-setting="phone_first.width"></label>
                            <label>Height <input class="platform-input" type="number" data-setting="phone_first.height"></label>
                        </fieldset>
                        <fieldset><legend>Phone · other photos</legend>
                            <label>Width <input class="platform-input" type="number" data-setting="phone.width"></label>
                            <label>Height <input class="platform-input" type="number" data-setting="phone.height"></label>
                            <label class="platform-translate-check"><input type="checkbox" data-setting="phone.split"> Cut each page into slices (after the first photo on the home; a last piece shorter than the height is dropped)</label>
                        </fieldset>
                        <fieldset><legend>WebP quality (0 = smallest file, 100 = best image)</legend>
                            <label>Screenshots <input type="range" min="0" max="100" step="1" data-setting="quality.screenshots" data-setting-output="q-shots"> <output data-output="q-shots"></output></label>
                            <label>Logo <input type="range" min="0" max="100" step="1" data-setting="quality.logo" data-setting-output="q-logo"> <output data-output="q-logo"></output></label>
                        </fieldset>
                        <fieldset><legend>Limits (desktop pages / phone images, 0 = no limit)</legend>
                            <label>Presentation <input class="platform-input" type="number" data-setting="limits.presentation.0"> <input class="platform-input" type="number" data-setting="limits.presentation.1"></label>
                            <label>Online shop <input class="platform-input" type="number" data-setting="limits.shop.0"> <input class="platform-input" type="number" data-setting="limits.shop.1"></label>
                            <label>Other <input class="platform-input" type="number" data-setting="limits.none.0"> <input class="platform-input" type="number" data-setting="limits.none.1"></label>
                        </fieldset>
                        <fieldset class="platform-project-settings-wide"><legend>Page clean-up before each screenshot</legend>
                            <label class="platform-translate-check"><input type="checkbox" data-setting="freeze_header"> Keep a fixed / sticky header once at the top of the image (like GoFullPage)</label>
                            <label class="platform-translate-check"><input type="checkbox" data-setting="hide_fixed"> Hide the other fixed elements (floating buttons, bottom bars, popups)</label>
                            <label class="platform-translate-check"><input type="checkbox" data-setting="hide_widgets"> Hide common widgets by name (WhatsApp / chat, accessibility, back-to-top, cookie banners)</label>
                            <label>CSS <textarea class="platform-input" rows="4" spellcheck="false" placeholder="#acwp-toolbar-btn { display: none !important; }" data-setting="css"></textarea></label>
                            <label>JavaScript (runs in the page after the CSS, can be async) <textarea class="platform-input" rows="4" spellcheck="false" placeholder="document.querySelector('.popup')?.remove();" data-setting="js"></textarea></label>
                        </fieldset>
                    </div>
                </details>
                <div class="platform-project-loader" data-project-loader hidden><span class="platform-project-spinner"></span><span data-project-loader-text>Working…</span><span class="platform-project-loader-time" data-project-loader-time>0s</span></div>
                <div class="platform-generate-warnings" data-project-status></div>
                <div class="platform-generate-toolbar">
                    <input class="platform-input platform-project-url" type="url" placeholder="https://example.com" data-project-url>
                    <button class="platform-button" type="button" data-project-action="analyze"><?php echo $icon('search'); ?>Analyze</button>
                    <label class="platform-translate-check" title="Off: after Analyze everything runs to the editor with the suggested pages, without stopping."><input type="checkbox" data-project-review checked> Stop to review pages and screenshots</label>
                    <button class="platform-button platform-button-ghost" type="button" data-project-action="install" style="display:none"><?php echo $icon('update'); ?>Install capture tools</button>
                    <span class="platform-status" data-project-state>Idle</span>
                </div>
                <div class="platform-project-notice" data-project-notice hidden></div>
                <div class="platform-project-form" data-project-form hidden>
                    <div class="platform-project-grid">
                        <label class="platform-translate-field"><span>Title</span><input class="platform-input" data-project-field="title"></label>
                        <label class="platform-translate-field"><span>Slug (_id and image folder)</span><input class="platform-input" data-project-field="slug"></label>
                        <label class="platform-translate-field"><span>Template project</span><select class="platform-input" data-project-field="template"></select></label>
                        <label class="platform-translate-field platform-project-wide"><span>SEO description</span><textarea class="platform-input" rows="2" data-project-field="description"></textarea></label>
                        <label class="platform-translate-field platform-project-wide"><span>Overview text</span><textarea class="platform-input" rows="3" data-project-field="overview"></textarea></label>
                    </div>
                    <div class="platform-project-section">
                        <div class="platform-generate-toolbar">
                            <strong>Colours</strong>
                            <label class="platform-translate-check"><input type="checkbox" data-project-field="use_colors" checked> use these (off keeps the template colours)</label>
                        </div>
                        <div class="platform-project-colors" data-project-colors>
                            <?php foreach (['primary' => 'Primary', 'secondary' => 'Secondary (text on primary)', 'canvas_primary' => 'Canvas primary (logo background)', 'canvas_secondary' => 'Canvas secondary (text on canvas)'] as $key => $label): ?>
                            <label class="platform-project-color"><span><?php echo $label; ?></span><span><input type="color" data-project-color-picker="<?php echo $key; ?>"><input class="platform-input" data-project-field="<?php echo $key; ?>" placeholder="#000000" maxlength="7" pattern="#[0-9a-fA-F]{6}"></span></label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="platform-project-section">
                        <strong>Technologies found</strong>
                        <div class="platform-project-chips" data-project-tech></div>
                    </div>
                    <div class="platform-project-section">
                        <strong>Logo</strong>
                        <div class="platform-project-logos" data-project-logos></div>
                        <label class="platform-project-file"><span>or upload a logo file (SVG, PNG, JPG, WebP; saved fitted in 300×300)</span><input type="file" accept=".svg,image/svg+xml,image/png,image/jpeg,image/webp" data-project-logo-file></label>
                    </div>
                    <div class="platform-generate-toolbar">
                        <strong>Screenshots</strong>
                        <label class="platform-translate-check"><input type="radio" name="project-source" value="capture" checked> Capture from the site</label>
                        <label class="platform-translate-check"><input type="radio" name="project-source" value="upload"> Upload my own screenshots</label>
                        <label class="platform-translate-field platform-project-limit"><span>Limit</span><select class="platform-input" data-project-field="limit">
                            <option value="presentation">Presentation / landing</option>
                            <option value="shop">Online shop</option>
                            <option value="none">Other</option>
                        </select></label>
                    </div>
                    <div class="platform-project-section" data-project-upload hidden>
                        <p class="platform-description">Take the screenshots in your own browser (DevTools → <em>Capture full size screenshot</em>, with device mode for the phone) and drop them here. PHP resizes and converts them: desktop to 1920px wide, phone to 420px cut at 1000px, cover to exactly 1280×720 (made from the home desktop screenshot when left empty).</p>
                        <div class="platform-project-uploads" data-project-uploads></div>
                        <div class="platform-generate-toolbar">
                            <button class="platform-button platform-button-sm platform-button-ghost" type="button" data-project-action="add-row"><?php echo $icon('add'); ?>Add page</button>
                        </div>
                    </div>
                    <div class="platform-project-section" data-project-capture>
                        <div class="platform-generate-toolbar">
                            <strong>Pages to capture</strong>
                            <button class="platform-button platform-button-sm platform-button-ghost" type="button" data-project-select="menu">Menu pages</button>
                            <button class="platform-button platform-button-sm platform-button-ghost" type="button" data-project-select="home">Home only</button>
                            <button class="platform-button platform-button-sm platform-button-ghost" type="button" data-project-select="none">None</button>
                            <label class="platform-translate-check"><input type="checkbox" data-project-field="phone" checked> Phone screenshots</label>
                            <span class="platform-status" data-project-count></span>
                        </div>
                        <div class="platform-project-links" data-project-links></div>
                    </div>
                    <div class="platform-generate-toolbar">
                        <button class="platform-button" type="button" data-project-action="capture"><?php echo $icon('image'); ?>Get screenshots</button>
                        <button class="platform-button" type="button" data-project-action="stop" style="display:none"><?php echo $icon('close'); ?>Stop</button>
                    </div>
                </div>
                <div class="platform-project-gallery" data-project-gallery hidden>
                    <div class="platform-generate-toolbar">
                        <strong>Review the images</strong>
                        <span class="platform-status">Click an image to see it bigger, × removes it.</span>
                    </div>
                    <div data-project-gallery-groups></div>
                    <div class="platform-generate-toolbar">
                        <button class="platform-button" type="button" data-project-action="create"><?php echo $icon('check'); ?>Create project, thumbnail &amp; translation</button>
                        <button class="platform-button platform-button-ghost" type="button" data-project-action="discard"><?php echo $icon('trash'); ?>Discard everything</button>
                    </div>
                </div>
                <div class="platform-generate-results" data-project-log></div>
                <div class="platform-project-lightbox" data-project-lightbox hidden><button type="button" class="platform-button platform-button-sm" data-project-lightbox-close>Close</button><div class="platform-project-lightbox-body"><img alt=""></div></div>
            </div>
        </section>

        <section class="platform-generate-panel" data-generate-panel-translate<?php echo $visible('translate'); ?>>
            <div class="platform-card">
                <div class="platform-card-header">
                    <h2 class="platform-card-title">Translate</h2>
                </div>
                <p class="platform-description">Translates every <code>data_*.json</code> of the default language into each target language folder with a local AI model (Ollama). Only new or changed texts are translated; finished translations are kept in <code>dev/platform/data/translations</code>, and texts you edit by hand in a target file are not overwritten while the English source stays the same.</p>
                <div class="platform-translate-modes" data-translate-modes>
                    <div class="platform-generate-toolbar">
                        <strong>Language output</strong>
                        <span class="platform-status" data-translate-modes-status>Loading...</span>
                    </div>
                    <p class="platform-description"><strong>Static HTML pages</strong>: a full copy of the site in <code>dist/&lt;lang&gt;/</code>, indexed by search engines (hreflang + sitemap). <strong>Frontend (JS &amp; JSON)</strong>: no HTML copy; the bulk render writes small dictionaries to <code>dist/i18n/&lt;lang&gt;/</code> (one shared file + one per page, only the texts that differ) and the default pages are translated in the browser behind the preloader. Not indexed. Run <em>Render → HTML Bulk Render</em> after changing this.</p>
                    <div class="platform-generate-toolbar" data-translate-modes-list></div>
                </div>
                <div class="platform-generate-warnings" data-translate-provider></div>
                <div class="platform-generate-toolbar">
                    <select class="platform-input platform-generate-select-sm" data-translate-lang></select>
                    <select class="platform-input platform-generate-select" data-translate-file>
                        <option value="">Loading files...</option>
                    </select>
                    <label class="platform-translate-check" title="On: every text is translated again and replaces what is in the target files, including your hand edits (your custom translations still win). Off: existing translations are kept; only missing texts and texts whose English changed are translated."><input type="checkbox" data-translate-overwrite> Overwrite existing translations</label>
                    <button class="platform-button" type="button" data-generate-action="translate"><?php echo $icon('update'); ?>Run translation</button>
                    <button class="platform-button" type="button" data-generate-action="translate-stop" style="display:none"><?php echo $icon('close'); ?>Stop</button>
                    <span class="platform-status" data-generate-status>Idle</span>
                </div>
                <div class="platform-generate-results" data-generate-results></div>
                <div class="platform-translate-rules" data-translate-rules>
                    <div class="platform-generate-toolbar">
                        <strong>What to translate</strong>
                        <button class="platform-button" type="button" data-generate-action="translate-rules-save"><?php echo $icon('save'); ?>Save rules</button>
                        <span class="platform-status" data-translate-rules-status>Loading...</span>
                    </div>
                    <p class="platform-description">Only text values are translated. Ticked keys are translated wherever they appear; unticked keys (ids, links, classes, dates…) are copied as they are, with everything inside them.</p>
                    <div class="platform-translate-rules-grid">
                        <div class="platform-translate-keys">
                            <div class="platform-generate-toolbar">
                                <input class="platform-input" type="search" placeholder="Filter keys or examples" data-translate-keys-filter>
                                <label class="platform-translate-check"><input type="checkbox" data-translate-keys-empty> Show keys without text</label>
                            </div>
                            <div class="platform-translate-keys-head"><span>Translate</span><span>Key</span><span>Texts</span><span>Example</span></div>
                            <div class="platform-translate-keys-list" data-translate-keys></div>
                        </div>
                        <div class="platform-translate-lists">
                            <label class="platform-translate-field">
                                <span>Never translate these words and names <small>(one per line, kept as written inside any text)</small></span>
                                <textarea class="platform-input" rows="10" data-translate-glossary></textarea>
                            </label>
                            <div class="platform-translate-overrides" data-translate-overrides></div>
                            <label class="platform-translate-field">
                                <span>Never translate these exact texts <small>(one per line, a value equal to one of them is copied)</small></span>
                                <textarea class="platform-input" rows="8" data-translate-skip-values></textarea>
                            </label>
                        </div>
                    </div>
                </div>
                <?php echo platform_render_vars('translation', 'translate'); ?>
            </div>
        </section>

        <section class="platform-generate-panel" data-generate-panel-thumbnails<?php echo $visible('thumbnails'); ?>>
            <div class="platform-card">
                <div class="platform-card-header">
                    <h2 class="platform-card-title">Thumbnails</h2>
                </div>
                <p class="platform-description">Builds one <code>thumbnail/thumbnail.webp</code> per render:true project (website screenshots when there are any, otherwise media images) from the template in <code>dev/platform/assets/img/project_thumbnail</code>.</p>
                <div class="platform-generate-warnings" data-thumbs-warnings></div>
                <div class="platform-generate-toolbar">
                    <select class="platform-input platform-generate-select" data-thumbs-project>
                        <option value="">Loading projects...</option>
                    </select>
                    <button class="platform-button" type="button" data-thumbs-action="preview"><?php echo $icon('view'); ?>Preview</button>
                    <button class="platform-button" type="button" data-thumbs-action="generate"><?php echo $icon('generate'); ?>Generate</button>
                    <button class="platform-button" type="button" data-thumbs-action="stop" style="display:none"><?php echo $icon('close'); ?>Stop</button>
                    <span class="platform-status" data-thumbs-status>Idle</span>
                </div>
                <div class="platform-generate-thumbs" data-thumbs-results></div>
                <?php echo platform_render_vars('thumbnails', 'generate-thumbnails'); ?>
            </div>
        </section>

        <section class="platform-generate-panel" data-generate-panel-resumes<?php echo $visible('resumes'); ?>>
            <div class="platform-card">
                <div class="platform-card-header">
                    <h2 class="platform-card-title">Resume Images</h2>
                </div>
                <p class="platform-description">Renders page 1 of each resume PDF (<code>data.media.pdf</code> of the resume items) in the browser with pdf.js and saves <code>img/&lt;output_folder&gt;/&lt;_id&gt;/&lt;_id&gt;.webp</code> (<code>width</code> px, height auto) and <code>&lt;_id&gt;-thumbnail.webp</code> (<code>thumbnail_width</code> px), then points <code>media.image</code> / <code>media.thumbnail</code> of the item to them.</p>
                <div class="platform-generate-warnings" data-resumes-warnings></div>
                <div class="platform-generate-toolbar">
                    <select class="platform-input platform-generate-select" data-resumes-select>
                        <option value="">Loading resumes...</option>
                    </select>
                    <button class="platform-button" type="button" data-resumes-action="preview"><?php echo $icon('view'); ?>Preview</button>
                    <button class="platform-button" type="button" data-resumes-action="generate"><?php echo $icon('generate'); ?>Generate</button>
                    <button class="platform-button" type="button" data-resumes-action="stop" style="display:none"><?php echo $icon('close'); ?>Stop</button>
                    <span class="platform-status" data-resumes-status>Idle</span>
                </div>
                <div class="platform-generate-thumbs" data-resumes-results></div>
                <?php echo platform_render_vars('resumes', 'generate-resumes'); ?>
            </div>
        </section>
    </div>
    <?php
    return ob_get_clean();
}
