/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import ConfirmModal, {InputConfirmModalParams} from '@components/modal/confirm-modal';
import ThumbnailRegenerator, {ThumbnailRegenerationState} from './thumbnail-regenerator';

const {$} = window;

/**
 * Bind the regeneration form and progress modal to the regenerator events.
 * Keep presentation and user interactions separate from batch execution.
 */
export default function initThumbnailRegenerationUI(): void {
  const $regenerateThumbnailsForm = $('form[name=regenerate_thumbnails]');
  const $regenerateThumbnailsButton = $('#regenerate-thumbnails-button');
  const $selectImage = $('#regenerate_thumbnails_image');
  const $selectImageType = $('#regenerate_thumbnails_image-type');
  const $parentImageFormat = $selectImageType.parents('.form-group');
  const formatsByTypes = $selectImage.data('formats');

  $parentImageFormat.hide();

  $selectImage.on('change', () => {
    const selectedImage: string = ($selectImage.val() ?? 'all').toString();

    $selectImageType.val(0);
    $selectImageType.children('option').hide();

    if (selectedImage === 'all') {
      $parentImageFormat.hide();
      return;
    }

    $parentImageFormat.show();

    formatsByTypes[selectedImage].forEach((formatId: number) => {
      $selectImageType.children(`option[value="${formatId}"]`).show();
    });

    $selectImageType.children('option[value="0"]').show();
  });

  const $progressModal = $('#thumbnail-regeneration-progress');
  const $labels = $progressModal.find('.js-thumbnail-labels');
  const domains: Record<string, string> = $labels.data('domain-labels');
  const phases: Record<string, string> = $labels.data('phase-labels');
  const $bar = $progressModal.find('.progress-bar');
  const $barText = $bar.find('span');
  const $phase = $progressModal.find('.js-thumbnail-phase');
  const $phaseDetails = $progressModal.find('.progress-details-text');
  const $status = $progressModal.find('.js-thumbnail-status');
  const $stop = $progressModal.find('.js-stop-thumbnail-regeneration');
  const $close = $progressModal.find('.js-close-thumbnail-regeneration');

  const regenerator = new ThumbnailRegenerator({
    startUrl: $regenerateThumbnailsForm.data('start-url'),
    batchUrl: $regenerateThumbnailsForm.data('batch-url'),
    cancelUrl: $regenerateThumbnailsForm.data('cancel-url'),
    token: $regenerateThumbnailsForm.data('token'),
    technicalError: $regenerateThumbnailsForm.data('technical-error'),
  });

  const beforeUnload = (event: BeforeUnloadEvent): void => {
    event.preventDefault();
    // Legacy compatibility; the browser supplies the displayed message.
    // eslint-disable-next-line no-param-reassign
    event.returnValue = ' ';
  };

  let confirming = false;
  let cancellingPrevious = false;
  let cancellableRunId: string | null = null;
  let $enabledControls: JQuery;

  const showStatus = (message: string, type: string): void => {
    $status.removeClass('d-none alert-info alert-success alert-warning alert-danger')
      .addClass(`alert-${type}`).text(message);
  };

  const showPhase = (domain: string, phase: string): void => {
    const label = phases[phase] ?? '';

    $phase.text(domains[domain] ? `${domains[domain]} — ${label}` : label);
    $phaseDetails.text(label);
  };

  const updateProgressBar = (width: number, text: string, value: number | null = null, animated = false): void => {
    $bar.css('width', `${width}%`).toggleClass('progress-bar-animated', animated)
      .attr({'aria-valuemin': 0, 'aria-valuemax': 100});

    if (value === null) {
      $bar.removeAttr('aria-valuenow');
    } else {
      $bar.attr('aria-valuenow', value);
    }

    $barText.text(text);
  };

  const showConfirmation = (options: InputConfirmModalParams, onConfirm: () => void): void => {
    confirming = true;
    let confirmed = false;

    new ConfirmModal({
      ...options,
      closable: true,
      confirmCallback: () => { confirmed = true; },
      closeCallback: () => {
        confirming = false;

        // Wait for hidden.bs.modal before opening progress or sending cancellation.
        if (confirmed) {
          onConfirm();
        }
      },
    }).show();
  };

  const afterProgressHidden = (callback: () => void): void => {
    const hideProgress = (): void => { $progressModal.modal('hide'); };

    $progressModal.one('hidden.bs.modal', () => {
      $progressModal.off('shown.bs.modal', hideProgress);
      callback();
    });

    // Bootstrap ignores hide while the opening transition is still running.
    $progressModal.one('shown.bs.modal', hideProgress);
    hideProgress();
  };

  regenerator.on('started', (cancelling = false) => {
    window.addEventListener('beforeunload', beforeUnload);
    cancellingPrevious = cancelling;

    $enabledControls = $regenerateThumbnailsForm.find(':input:enabled');
    $enabledControls.prop('disabled', true);

    // Cancelling a previous run does not require opening the progress modal.
    if (cancellingPrevious) {
      return;
    }

    $status.removeClass('alert-info alert-success alert-warning alert-danger').addClass('d-none').text('');
    showPhase('', 'prepare');
    updateProgressBar(0, '');
    $close.addClass('d-none');
    $stop.removeClass('d-none').prop('disabled', false);
    $progressModal.modal('show');
  });

  regenerator.on('phaseStarted', (domain: string, phase: string) => {
    if (cancellingPrevious) {
      return;
    }

    // Show indeterminate progress until the first checkpoint of the new phase.
    showPhase(domain, phase);
    updateProgressBar(100, '', null, true);
  });

  regenerator.on('progress', (state: ThumbnailRegenerationState) => {
    if (cancellingPrevious) {
      return;
    }

    showPhase(state.domain, state.phase);

    const percent = state.total > 0 ? Math.min(100, Math.max(0, (state.processed / state.total) * 100)) : 100;

    updateProgressBar(
      percent,
      state.total > 0 ? `${state.processed}/${state.total}` : phases[state.phase],
      state.total > 0 ? percent : null,
      state.total === 0 && state.status === 'running',
    );
  });

  regenerator.on('stopping', () => {
    if (cancellingPrevious) {
      return;
    }

    $stop.prop('disabled', true);
    showStatus($labels.data('stopping'), 'info');
  });

  regenerator.on('finished', () => {
    showStatus($labels.data('success'), 'success');
    ($regenerateThumbnailsForm.get(0) as HTMLFormElement).reset();
    $selectImage.trigger('change');
  });

  regenerator.on('cancelled', () => {
    if (cancellingPrevious) {
      window.showSuccessMessage($labels.data('cancelled'));
    } else {
      showStatus($labels.data('cancelled'), 'warning');
    }
  });

  regenerator.on('failed', (message: string) => {
    if (cancellingPrevious) {
      window.showErrorMessage(message);
    } else {
      showStatus(message, 'danger');
    }
  });

  regenerator.on('conflict', (runId: string) => {
    // Defer the cancellation confirmation until the current operation has settled.
    confirming = true;
    cancellableRunId = runId;
  });

  regenerator.on('settled', () => {
    window.removeEventListener('beforeunload', beforeUnload);
    $enabledControls.prop('disabled', false);

    if (cancellingPrevious) {
      cancellingPrevious = false;
      return;
    }

    $bar.removeClass('progress-bar-animated');
    $stop.addClass('d-none');
    $close.removeClass('d-none');

    if (cancellableRunId === null) {
      return;
    }

    const runId = cancellableRunId;
    cancellableRunId = null;

    afterProgressHidden(() => showConfirmation({
      id: 'regeneration-cancel-confirm-modal',
      confirmTitle: $regenerateThumbnailsForm.data('cancel-title'),
      confirmMessage: $regenerateThumbnailsForm.data('cancel-message'),
      closeButtonLabel: $regenerateThumbnailsForm.data('cancel-keep'),
      confirmButtonLabel: $regenerateThumbnailsForm.data('cancel-apply'),
    }, () => { regenerator.cancel(runId); }));
  });

  $stop.on('click', () => regenerator.stop());
  $close.on('click', () => $progressModal.modal('hide'));
  $progressModal.on('hide.bs.modal', (event) => {
    if (regenerator.isRunning()) {
      event.preventDefault();
    }
  });

  $regenerateThumbnailsForm.on('submit', (event) => {
    event.preventDefault();

    if (confirming || regenerator.isRunning()) {
      return;
    }

    showConfirmation({
      id: 'regeneration-confirm-modal',
      confirmTitle: $regenerateThumbnailsButton.data('confirm-title'),
      confirmMessage: $regenerateThumbnailsButton.data('confirm-message'),
      closeButtonLabel: $regenerateThumbnailsButton.data('confirm-cancel'),
      confirmButtonLabel: $regenerateThumbnailsButton.data('confirm-apply'),
    }, () => { regenerator.start($regenerateThumbnailsForm.serializeArray()); });
  });
}
