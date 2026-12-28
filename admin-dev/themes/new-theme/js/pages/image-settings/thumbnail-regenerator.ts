/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

import {EventEmitter} from 'events';
import ImportBatchSizeCalculator from '@pages/import-data/ImportBatchSizeCalculator';

export interface ThumbnailRegenerationState {
  runId: string;
  sequence: number;
  status: 'running' | 'finished' | 'cancelled' | 'failed';
  domain: string;
  phase: string;
  nextDomain: string;
  nextPhase: string;
  processed: number;
  total: number;
  batchCount: number;
  phaseFinished: boolean;
  errors: string[];
}

interface Options {
  startUrl: string;
  batchUrl: string;
  cancelUrl: string;
  token: string;
  technicalError: string;
}

interface ThumbnailRequestError extends Error {
  cancellableRunId?: string;
}

/** Sequential transport and batch adaptation; the page owns modal rendering. */
export default class ThumbnailRegenerator extends EventEmitter {
  private running = false;

  private stopRequested = false;

  constructor(private readonly options: Options) {
    super();
  }

  isRunning(): boolean {
    return this.running;
  }

  /**
   * Request cancellation before the next batch, without interrupting an in-flight request.
   */
  stop(): void {
    if (this.running && !this.stopRequested) {
      this.stopRequested = true;
      this.emit('stopping');
    }
  }

  /**
   * Emits started without an argument, then progress for confirmed checkpoints.
   * phaseStarted identifies the requested domain/phase, which may differ from
   * the last progress checkpoint. Stop also emits stopping.
   * finished, cancelled, conflict or failed precedes settled, including on errors.
   */
  async start(formData: JQuery.NameValuePair[]): Promise<void> {
    if (this.running) {
      return;
    }

    this.running = true;
    this.stopRequested = false;

    try {
      this.emit('started');

      if (!window.crypto?.getRandomValues) {
        throw new Error(this.options.technicalError);
      }

      const bytes = window.crypto.getRandomValues(new Uint8Array(16));
      const requestId = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

      let state = await this.request(this.options.startUrl, [
        ...formData,
        {name: 'requestId', value: requestId},
      ]);

      this.emit('progress', state);

      let phase = '';
      let limit = 1;
      let calculator = new ImportBatchSizeCalculator();

      while (state.status === 'running') {
        if (this.stopRequested) {
          // Wait for cancellation before reporting the terminal state.
          // eslint-disable-next-line no-await-in-loop
          state = await this.request(this.options.cancelUrl, [
            {name: 'runId', value: state.runId},
          ]);
          this.emit('progress', state);
          break;
        }

        const nextPhase = `${state.nextDomain}:${state.nextPhase}`;
        const phaseChanged = phase !== nextPhase;

        // Processing costs may differ between domains and phases; reset adaptation.
        if (phaseChanged) {
          calculator = new ImportBatchSizeCalculator();
          calculator.minBatchSize = 1;
          calculator.maxBatchSize = 100;
          limit = 1;
          phase = nextPhase;
        }

        calculator.markImportStart();
        const response = this.request(this.options.batchUrl, [
          {name: 'runId', value: state.runId},
          {name: 'sequence', value: String(state.sequence + 1)},
          {name: 'limit', value: String(limit)},
        ]);

        if (phaseChanged) {
          this.emit('phaseStarted', state.nextDomain, state.nextPhase);
        }

        // Each batch depends on the checkpoint returned by the previous request.
        // eslint-disable-next-line no-await-in-loop
        state = await response;
        calculator.markImportEnd();

        this.emit('progress', state);

        // Adapt using the number of units actually processed, not the requested limit.
        if (state.batchCount > 0 && calculator.actualExecutionTime > 0) {
          limit = calculator.calculateBatchSize(state.batchCount);
        }
      }

      this.emit(state.status === 'finished' ? 'finished' : 'cancelled');
    } catch (error) {
      const runId = (error as ThumbnailRequestError | null)?.cancellableRunId;

      if (runId) {
        this.emit('conflict', runId);
      } else {
        this.emit('failed', error instanceof Error ? error.message : this.options.technicalError);
      }
    } finally {
      this.running = false;
      this.emit('settled');
    }
  }

  /**
   * Cancels a previous run independently: started(true), stopping, then progress
   * and cancelled on confirmation, or failed on error. Always ends with settled.
   * Both operations ignore calls while already running and emit no events then.
   */
  async cancel(runId: string): Promise<void> {
    if (this.running) {
      return;
    }

    this.running = true;
    this.stopRequested = true;

    try {
      this.emit('started', true);
      this.emit('stopping');

      const state = await this.request(this.options.cancelUrl, [{name: 'runId', value: runId}]);

      if (state.runId !== runId || state.status !== 'cancelled') {
        throw new Error(this.options.technicalError);
      }

      this.emit('progress', state);
      this.emit('cancelled');
    } catch (error) {
      this.emit('failed', error instanceof Error ? error.message : this.options.technicalError);
    } finally {
      this.running = false;
      this.emit('settled');
    }
  }

  /**
   * Send and validate a regeneration request, normalizing errors without automatic retries.
   */
  private async request(url: string, data: JQuery.NameValuePair[]): Promise<ThumbnailRegenerationState> {
    try {
      const state: ThumbnailRegenerationState = await $.ajax({
        url,
        method: 'POST',
        dataType: 'json',
        data: [...data, {name: '_token', value: this.options.token}],
      });

      if (!state || !['running', 'finished', 'cancelled', 'failed'].includes(state.status)) {
        throw new Error(this.options.technicalError);
      }

      if (state.status === 'failed') {
        throw new Error(this.responseErrorMessage(state.errors));
      }

      if (
        !/^[a-f0-9]{32}$/.test(state.runId)
        || !Number.isInteger(state.sequence)
        || state.sequence < 0
        || !Number.isFinite(state.processed)
        || !Number.isFinite(state.total)
        || !Number.isInteger(state.batchCount)
        || typeof state.nextPhase !== 'string'
        || typeof state.nextDomain !== 'string'
      ) {
        throw new Error(this.options.technicalError);
      }

      return state;
    } catch (error) {
      if (error instanceof Error) {
        throw error;
      }

      const response = (error as JQuery.jqXHR | null)?.responseJSON;
      const requestError: ThumbnailRequestError = new Error(this.responseErrorMessage(response?.errors ?? [response?.message]));

      if (
        url === this.options.startUrl
        && (error as JQuery.jqXHR | null)?.status === 409
        && response?.status === 'failed'
        && response.errorCode === 1
        && typeof response.cancellableRunId === 'string'
        && /^[a-f0-9]{32}$/.test(response.cancellableRunId)
      ) {
        requestError.cancellableRunId = response.cancellableRunId;
      }

      throw requestError;
    }
  }

  private responseErrorMessage(messages: unknown): string {
    const message = Array.isArray(messages)
      ? messages.filter((value: unknown) => typeof value === 'string').join('\n')
      : '';

    return message || this.options.technicalError;
  }
}
