<?php
/** Shared block editor toolbars and dialogs. */
$peLeaveTitle = $peLeaveTitle ?? 'Save this page?';
?>
    <!-- Text selection toolbar -->
    <div data-pe-selbar class="ashwa-pe-selbar" hidden role="toolbar" aria-label="Format">
      <button type="button" data-rte-cmd="bold" title="Bold"><b>B</b></button>
      <button type="button" data-rte-cmd="italic" title="Italic"><i>I</i></button>
      <button type="button" data-rte-cmd="underline" title="Underline"><u>U</u></button>
      <span class="ashwa-pe-selbar-sep"></span>
      <button type="button" data-pe-align="left" title="Align left"><?= ashwa_icon('align-left', 'size-3.5') ?></button>
      <button type="button" data-pe-align="center" title="Align center"><?= ashwa_icon('align-center', 'size-3.5') ?></button>
      <button type="button" data-pe-align="right" title="Align right"><?= ashwa_icon('align-right', 'size-3.5') ?></button>
      <button type="button" data-pe-align="justify" title="Justify"><?= ashwa_icon('align-justify', 'size-3.5') ?></button>
      <span class="ashwa-pe-selbar-sep"></span>
      <button type="button" data-pe-color-open="fore" class="ashwa-pe-color-btn" title="Text color"><span>A</span></button>
      <button type="button" data-pe-color-open="back" class="ashwa-pe-color-btn ashwa-pe-color-bg" title="Background">A</button>
      <button type="button" data-pe-dropcap class="ashwa-pe-color-btn" title="Drop cap">Aa</button>
      <span class="ashwa-pe-selbar-sep"></span>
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
      <button type="button" data-rte-cmd="createLink" title="Link"><?= ashwa_icon('external-link', 'size-3.5') ?></button>
      <button type="button" data-rte-cmd="removeFormat" title="Clear">✕</button>
    </div>
    <div data-pe-palette class="ashwa-pe-palette" hidden>
      <p class="ashwa-pe-palette-label" data-pe-palette-label>Text color</p>
      <div class="ashwa-pe-palette-grid" data-pe-palette-grid></div>
      <label class="ashwa-pe-custom-color">Any color
        <input type="color" value="#18181b" data-pe-custom-color aria-label="Custom color">
      </label>
    </div>

    <!-- Block toolbar -->
    <div data-pe-blockbar class="ashwa-pe-blockbar" hidden role="toolbar" aria-label="Block">
      <span data-pe-block-type class="ashwa-pe-block-type" title="Block"><?= ashwa_icon('file-text', 'size-3.5') ?></span>
      <span class="ashwa-pe-block-grip" data-pe-drag-handle title="Drag" draggable="false"><?= ashwa_icon('grip-vertical', 'size-3.5') ?></span>
      <button type="button" data-pe-block-act="move-up" title="Move up"><?= ashwa_icon('chevron-up', 'size-3.5') ?></button>
      <button type="button" data-pe-block-act="move-down" title="Move down"><?= ashwa_icon('chevron-down', 'size-3.5') ?></button>
      <span class="ashwa-pe-selbar-sep"></span>
      <button type="button" data-pe-align="left" title="Align left"><?= ashwa_icon('align-left', 'size-3.5') ?></button>
      <button type="button" data-pe-align="center" title="Align center"><?= ashwa_icon('align-center', 'size-3.5') ?></button>
      <button type="button" data-pe-align="right" title="Align right"><?= ashwa_icon('align-right', 'size-3.5') ?></button>
      <span class="ashwa-pe-toolgroup" data-pe-for="image">
        <span class="ashwa-pe-selbar-sep"></span>
        <label class="ashwa-pe-width-wrap" title="Image size">
          <input type="range" min="20" max="100" value="100" data-pe-img-size aria-label="Image size">
        </label>
        <input type="text" data-pe-alt class="ashwa-pe-alt" placeholder="Alt text" title="Alt text">
        <button type="button" data-pe-block-act="replace" title="Replace"><?= ashwa_icon('image', 'size-3.5') ?></button>
      </span>
      <span class="ashwa-pe-toolgroup" data-pe-for="divider">
        <span class="ashwa-pe-selbar-sep"></span>
        <input type="color" data-pe-hr-color value="#d4d4d8" title="Line color" aria-label="Line color">
        <input type="range" min="1" max="16" value="2" data-pe-hr-size title="Thickness" aria-label="Line thickness">
        <select data-pe-hr-style class="ashwa-pe-mini" title="Line style" aria-label="Line style">
          <option value="solid">Solid</option>
          <option value="dashed">Dashed</option>
          <option value="dotted">Dotted</option>
        </select>
        <select data-pe-hr-width class="ashwa-pe-mini" title="Line width" aria-label="Line width">
          <option value="100%">Full</option>
          <option value="70%">Medium</option>
          <option value="40%">Short</option>
        </select>
      </span>
      <span class="ashwa-pe-toolgroup" data-pe-for="table">
        <span class="ashwa-pe-selbar-sep"></span>
        <button type="button" data-pe-block-act="row-add" title="Add row">+ Row</button>
        <button type="button" data-pe-block-act="row-del" title="Delete row">− Row</button>
        <button type="button" data-pe-block-act="col-add" title="Add column">+ Col</button>
        <button type="button" data-pe-block-act="col-del" title="Delete column">− Col</button>
      </span>
      <span class="ashwa-pe-toolgroup" data-pe-for="columns">
        <span class="ashwa-pe-selbar-sep"></span>
        <button type="button" data-pe-block-act="cols-add" title="Add column">+ Col</button>
        <button type="button" data-pe-block-act="cols-del" title="Remove column">− Col</button>
      </span>
      <span class="ashwa-pe-selbar-sep"></span>
      <button type="button" data-pe-block-act="delete" title="Delete"><?= ashwa_icon('trash', 'size-3.5') ?></button>
    </div>

    <!-- Leave warning -->
    <div data-pe-leave hidden class="ashwa-pe-modal-root" role="dialog" aria-modal="true" aria-labelledby="pe-leave-title">
      <div class="ashwa-pe-modal" data-pe-leave-panel>
        <p id="pe-leave-title" class="ashwa-pe-modal-title"><?= e($peLeaveTitle) ?></p>
        <p class="ashwa-pe-modal-text">You have unsaved edits. Save a draft, discard them, or stay here.</p>
        <div class="ashwa-pe-modal-actions">
          <button type="button" data-pe-leave-cancel class="<?= e($btnLight) ?>">Cancel</button>
          <button type="button" data-pe-leave-discard class="<?= e($btnLight) ?>">Discard</button>
          <button type="button" data-pe-leave-save class="<?= e($btnDark) ?>">Save draft</button>
        </div>
      </div>
    </div>

    <!-- Image insert / replace (no browser prompt) -->
    <div data-pe-media hidden class="ashwa-pe-modal-root" role="dialog" aria-modal="true" aria-labelledby="pe-media-title">
      <div class="ashwa-pe-modal ashwa-pe-modal-lg" data-pe-media-panel>
        <div class="ashwa-pe-modal-head">
          <div>
            <p id="pe-media-title" class="ashwa-pe-modal-title">Insert image</p>
            <p class="ashwa-pe-modal-text">Upload or pick from library, then set width.</p>
          </div>
          <button type="button" data-pe-media-close class="grid size-9 place-items-center rounded-full hover:bg-foreground/5" aria-label="Close">✕</button>
        </div>
        <div class="ashwa-pe-media-tools">
          <button type="button" data-pe-media-upload class="<?= e($btnLight) ?> !py-2 text-[12px]">Upload</button>
          <input type="file" accept="image/*" hidden data-pe-media-file>
          <label class="ashwa-pe-width-field">Width
            <select data-pe-media-width>
              <option value="100%">Full width</option>
              <option value="75%">75%</option>
              <option value="50%">50%</option>
              <option value="33%">33%</option>
            </select>
          </label>
          <button type="button" data-pe-media-insert class="<?= e($btnDark) ?> !py-2 text-[12px]" hidden>Insert selected</button>
        </div>
        <div class="ashwa-pe-media-grid" data-pe-media-grid><p class="text-sm text-muted">Loading…</p></div>
      </div>
    </div>

    <!-- Inline field dialog (link / video / shortcode) -->
    <div data-pe-field hidden class="ashwa-pe-modal-root" role="dialog" aria-modal="true">
      <div class="ashwa-pe-modal" data-pe-field-panel>
        <p class="ashwa-pe-modal-title" data-pe-field-title>Enter value</p>
        <input type="text" data-pe-field-input class="<?= e($input) ?> mt-3" placeholder="">
        <div class="ashwa-pe-modal-actions">
          <button type="button" data-pe-field-cancel class="<?= e($btnLight) ?>">Cancel</button>
          <button type="button" data-pe-field-ok class="<?= e($btnDark) ?>">Insert</button>
        </div>
      </div>
    </div>
