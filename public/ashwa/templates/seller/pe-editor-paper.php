<?php
/** Shared block editor canvas. Expects $edit. */
?>
          <input name="title" maxlength="255" value="<?= e((string)($edit['title'] ?? '')) ?>" class="ashwa-pe-title" placeholder="Add title">

          <div class="ashwa-pe-editor-wrap">
            <div class="ashwa-pe-toolbar">
              <div class="ashwa-pe-insert">
                <button type="button" data-pe-insert-open class="ashwa-pe-insert-btn" aria-expanded="false" aria-haspopup="dialog">
                  <?= ashwa_icon('plus', 'size-4') ?>
                  <span>Add</span>
                </button>
                <div data-pe-insert-menu class="ashwa-pe-insert-panel" hidden role="dialog" aria-label="Insert">
                  <div class="ashwa-pe-insert-panel-head">
                    <p class="ashwa-pe-insert-panel-title">Tools</p>
                    <button type="button" data-pe-insert-close class="ashwa-pe-insert-close" aria-label="Close">✕</button>
                  </div>
                  <div class="ashwa-pe-insert-scroll">
                    <?php
                      $insertGroups = [
                        'Text' => [
                          ['formatBlock:p', 'file-text', 'Paragraph'],
                          ['formatBlock:h1', 'file-text', 'H1'],
                          ['formatBlock:h2', 'file-text', 'H2'],
                          ['formatBlock:h3', 'file-text', 'H3'],
                          ['formatBlock:h4', 'file-text', 'H4'],
                          ['formatBlock:blockquote', 'quote', 'Quote'],
                          ['formatBlock:pre', 'file-text', 'Code'],
                          ['insertUnorderedList', 'menu', 'Bullets'],
                          ['insertOrderedList', 'menu', 'Numbers'],
                        ],
                        'Media' => [
                          ['insertImage', 'image', 'Image'],
                          ['insertVideo', 'play', 'Video'],
                          ['insertGallery', 'images', 'Gallery'],
                          ['createLink', 'external-link', 'Link'],
                          ['unlink', 'x', 'Unlink'],
                        ],
                        'Layout' => [
                          ['insertTable', 'layout-grid', 'Table'],
                          ['insertColumns', 'layout-dashboard', 'Columns'],
                          ['insertHr', 'minus', 'Divider'],
                          ['insertSpacer', 'minus', 'Spacer'],
                          ['insertButton', 'sparkles', 'Button'],
                          ['insertShortcode', 'sparkles', 'Shortcode'],
                          ['insertHtml', 'file-text', 'HTML'],
                        ],
                        'Edit' => [
                          ['bold', 'file-text', 'Bold'],
                          ['italic', 'file-text', 'Italic'],
                          ['underline', 'file-text', 'Underline'],
                          ['strikeThrough', 'minus', 'Strike'],
                          ['justifyLeft', 'align-left', 'Left'],
                          ['justifyCenter', 'align-center', 'Center'],
                          ['justifyRight', 'align-right', 'Right'],
                          ['justifyFull', 'align-justify', 'Justify'],
                          ['indent', 'chevron-right', 'Indent'],
                          ['outdent', 'chevron-left', 'Outdent'],
                          ['undo', 'arrow-left', 'Undo'],
                          ['redo', 'external-link', 'Redo'],
                          ['removeFormat', 'x', 'Clear'],
                        ],
                      ];
                      foreach ($insertGroups as $gLabel => $items):
                    ?>
                      <p class="ashwa-pe-insert-label"><?= e($gLabel) ?></p>
                      <div class="ashwa-pe-insert-tiles">
                        <?php foreach ($items as [$cmd, $ico, $lab]): ?>
                          <button type="button" data-rte-cmd="<?= e($cmd) ?>" class="ashwa-pe-tile" title="<?= e($lab) ?>">
                            <span class="ashwa-pe-tile-box"><?= ashwa_icon($ico, 'size-3.5') ?></span>
                            <span class="ashwa-pe-tile-lab"><?= e($lab) ?></span>
                          </button>
                        <?php endforeach; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>

              <div class="ashwa-pe-fmt" role="toolbar" aria-label="Format">
                <button type="button" data-rte-cmd="bold" title="Bold"><b>B</b></button>
                <button type="button" data-rte-cmd="italic" title="Italic"><i>I</i></button>
                <button type="button" data-rte-cmd="underline" title="Underline"><u>U</u></button>
                <button type="button" data-rte-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
                <span class="ashwa-pe-selbar-sep"></span>
                <select data-pe-block-style class="ashwa-pe-list-style" title="Apply style" aria-label="Apply style">
                  <option value="">Style</option>
                  <option value="p">Paragraph</option>
                  <option value="h1">Heading 1</option>
                  <option value="h2">Heading 2</option>
                  <option value="h3">Heading 3</option>
                  <option value="h4">Heading 4</option>
                  <option value="blockquote">Quote</option>
                  <option value="pre">Code</option>
                </select>
                <button type="button" data-pe-case-btn="upper" class="ashwa-pe-case" title="UPPERCASE">TT</button>
                <button type="button" data-pe-case-btn="lower" class="ashwa-pe-case" title="lowercase">tt</button>
                <button type="button" data-pe-case-btn="cap" class="ashwa-pe-case" title="Capitalize">Tt</button>
                <select data-pe-lh class="ashwa-pe-list-style" title="Line spacing" aria-label="Line spacing">
                  <option value="">Line</option>
                  <option value="1">1.0</option>
                  <option value="1.15">1.15</option>
                  <option value="1.4">1.4</option>
                  <option value="1.7">1.7</option>
                  <option value="2">2.0</option>
                  <option value="2.5">2.5</option>
                </select>
                <span class="ashwa-pe-selbar-sep"></span>
                <button type="button" data-pe-align="left" title="Align left"><?= ashwa_icon('align-left', 'size-3.5') ?></button>
                <button type="button" data-pe-align="center" title="Align center"><?= ashwa_icon('align-center', 'size-3.5') ?></button>
                <button type="button" data-pe-align="right" title="Align right"><?= ashwa_icon('align-right', 'size-3.5') ?></button>
                <button type="button" data-pe-align="justify" title="Justify"><?= ashwa_icon('align-justify', 'size-3.5') ?></button>
                <span class="ashwa-pe-selbar-sep"></span>
                <button type="button" data-pe-color-open="fore" class="ashwa-pe-color-btn" title="Text color"><span>A</span></button>
                <button type="button" data-pe-color-open="back" class="ashwa-pe-color-btn ashwa-pe-color-bg" title="Background color">A</button>
                <button type="button" data-pe-dropcap class="ashwa-pe-color-btn" title="Drop cap">Aa</button>
                <span class="ashwa-pe-selbar-sep"></span>
                <button type="button" data-pe-list="disc" title="Bullets">•</button>
                <button type="button" data-pe-list="decimal" title="Numbers">1.</button>
                <select data-pe-list-style class="ashwa-pe-list-style" title="List style" aria-label="List style">
                  <option value="">Style</option>
                  <option value="disc">• Bullets</option>
                  <option value="circle">○ Circle</option>
                  <option value="square">■ Square</option>
                  <option value="decimal">1. Numbers</option>
                  <option value="lower-alpha">a. Letters</option>
                  <option value="upper-roman">I. Roman</option>
                </select>
                <button type="button" data-rte-cmd="createLink" title="Link"><?= ashwa_icon('external-link', 'size-3.5') ?></button>
              </div>

              <div class="ashwa-pe-hist" role="group" aria-label="History">
                <button type="button" data-rte-cmd="undo" title="Undo">Undo</button>
                <button type="button" data-rte-cmd="redo" title="Redo">Redo</button>
              </div>
              <div class="ashwa-pe-mode-tabs">
                <button type="button" data-rte-mode="visual" class="is-on">Visual</button>
                <button type="button" data-rte-mode="html">Code</button>
              </div>
            </div>

            <div data-rte-editor contenteditable="true" class="ashwa-pe-editor" data-placeholder="Start writing, or use Insert block…"><?= (string)($edit['content'] ?? '') ?></div>
            <button type="button" data-pe-insert-open class="ashwa-pe-add-bottom" aria-label="Add block at bottom">
              <?= ashwa_icon('plus', 'size-4') ?> Add block
            </button>
            <textarea data-rte-html hidden class="ashwa-pe-html" spellcheck="false"></textarea>
            <p class="ashwa-pe-meta"><span data-rte-words>0 words</span></p>
          </div>
