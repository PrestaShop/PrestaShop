/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
/* eslint-env mocha */
/* global globalThis:readonly */

import {expect} from 'chai';
import ThumbnailRegenerator from '../../../js/pages/image-settings/thumbnail-regenerator';
import ImportBatchSizeCalculator from '../../../js/pages/import-data/ImportBatchSizeCalculator';

const state = (values = {}) => ({
  runId: 'a'.repeat(32),
  sequence: 0,
  status: 'running',
  domain: 'products',
  phase: 'generate',
  nextDomain: 'products',
  nextPhase: 'generate',
  processed: 0,
  total: 3,
  batchCount: 0,
  phaseFinished: false,
  errors: [],
  ...values,
});

describe('thumbnail regeneration requests', () => {
  let previousWindow;
  let previousJQuery;
  let previousMarkEnd;
  let client;
  let calls;

  beforeEach(() => {
    previousWindow = globalThis.window;
    previousJQuery = globalThis.$;
    previousMarkEnd = ImportBatchSizeCalculator.prototype.markImportEnd;
    calls = [];
    globalThis.window = {crypto: {getRandomValues: (bytes) => bytes.fill(1)}, $: {}};
    globalThis.$ = globalThis.window.$;
    client = new ThumbnailRegenerator({
      startUrl: 'start',
      batchUrl: 'batch',
      cancelUrl: 'cancel',
      token: 'csrf',
      technicalError: 'Localized network error',
    });
  });

  afterEach(() => {
    if (previousJQuery === undefined) {
      delete globalThis.$;
    } else {
      globalThis.$ = previousJQuery;
    }

    if (previousWindow === undefined) {
      delete globalThis.window;
    } else {
      globalThis.window = previousWindow;
    }
    ImportBatchSizeCalculator.prototype.markImportEnd = previousMarkEnd;
  });

  it('prevents a second start and waits for the current batch before cancelling', async () => {
    let resolveBatch;
    const pending = new Promise((resolve) => { resolveBatch = resolve; });
    window.$.ajax = ({url}) => {
      calls.push(url);
      if (url === 'batch') return pending;

      return Promise.resolve(state({status: url === 'cancel' ? 'cancelled' : 'running'}));
    };
    let cancelled = false;
    const phases = [];
    client.on('phaseStarted', (domain, phase) => { phases.push([domain, phase]); });
    client.on('cancelled', () => { cancelled = true; });
    const completion = client.start([]);
    await client.start([]);
    await new Promise((resolve) => { setImmediate(resolve); });
    expect(calls).to.deep.equal(['start', 'batch']);
    client.stop();
    expect(calls).to.deep.equal(['start', 'batch']);
    resolveBatch(state({
      sequence: 1,
      batchCount: 1,
      processed: 1,
      nextPhase: 'watermark',
      phaseFinished: true,
    }));
    await completion;
    expect(calls).to.deep.equal(['start', 'batch', 'cancel']);
    expect(cancelled).to.equal(true);
    expect(phases).to.deep.equal([['products', 'generate']]);
    expect(client.isRunning()).to.equal(false);
  });

  it('stops on a failed state even with error code zero', async () => {
    const replies = [state(), state({status: 'failed', errorCode: 0, errors: ['Localized image error']})];
    window.$.ajax = ({url}) => { calls.push(url); return Promise.resolve(replies.shift()); };
    let message;
    client.on('failed', (value) => { message = value; });
    await client.start([]);
    expect(calls).to.deep.equal(['start', 'batch']);
    expect(message).to.equal('Localized image error');
    expect(client.isRunning()).to.equal(false);
  });

  it('adapts using completed units and resets the limit on phase changes', async () => {
    const durations = [0, 1000, 1000, 1000, 1000, 1000];
    ImportBatchSizeCalculator.prototype.markImportEnd = function () { this.actualExecutionTime = durations.shift(); };
    const replies = [
      state(),
      state({sequence: 1, batchCount: 1, processed: 1}),
      state({sequence: 2, batchCount: 1, processed: 2}),
      state({sequence: 3, batchCount: 1, processed: 3}),
      state({
        sequence: 4,
        batchCount: 1,
        processed: 4,
        nextPhase: 'watermark',
        phaseFinished: true,
      }),
      state({
        sequence: 5,
        phase: 'watermark',
        nextDomain: 'categories',
        nextPhase: 'generate',
        phaseFinished: true,
      }),
      state({
        sequence: 6,
        domain: 'categories',
        nextDomain: 'categories',
        status: 'finished',
      }),
    ];
    window.$.ajax = ({url, data}) => {
      if (url === 'batch') calls.push(data.find((entry) => entry.name === 'limit').value);

      return Promise.resolve(replies.shift());
    };
    const phases = [];
    let finished = false;
    client.on('phaseStarted', (domain, phase) => { phases.push([domain, phase, calls.length]); });
    client.on('finished', () => { finished = true; });
    await client.start([]);
    expect(calls).to.deep.equal(['1', '1', '4', '4', '1', '1']);
    expect(phases).to.deep.equal([
      ['products', 'generate', 1], ['products', 'watermark', 5], ['categories', 'generate', 6],
    ]);
    expect(finished).to.equal(true);
    expect(client.isRunning()).to.equal(false);
  });

  it('reports a network failure without retrying', async () => {
    // jQuery rejects with a jqXHR rather than an Error instance.
    // eslint-disable-next-line prefer-promise-reject-errors
    window.$.ajax = ({url}) => { calls.push(url); return Promise.reject({status: 502}); };
    let message;
    client.on('failed', (value) => { message = value; });
    await client.start([]);
    expect(calls).to.deep.equal(['start']);
    expect(message).to.equal('Localized network error');
    expect(client.isRunning()).to.equal(false);
  });

  [
    {
      label: 'own reservation',
      status: 409,
      values: {},
      expected: 'b'.repeat(32),
    },
    {label: 'undisclosed conflict', status: 409, values: {cancellableRunId: undefined}},
    {label: 'invalid run ID', status: 409, values: {cancellableRunId: 'invalid'}},
    {label: 'other error code', status: 409, values: {errorCode: 4}},
    {label: 'forbidden request', status: 403, values: {}},
  ].forEach(({
    label, status, values, expected,
  }) => {
    it(`handles ${label} without sending automatic cancellation or batch requests`, async () => {
      let conflict;
      let failure;
      client.on('conflict', (runId) => { conflict = runId; });
      client.on('failed', (message) => { failure = message; });
      const responseJSON = {
        status: 'failed', errorCode: 1, errors: ['Localized conflict'], cancellableRunId: 'b'.repeat(32), ...values,
      };
      // eslint-disable-next-line prefer-promise-reject-errors
      window.$.ajax = ({url}) => { calls.push(url); return Promise.reject({status, responseJSON}); };
      await client.start([]);
      expect(calls).to.deep.equal(['start']);
      expect(conflict).to.equal(expected);
      expect(failure).to.equal(expected ? undefined : 'Localized conflict');
      expect(client.isRunning()).to.equal(false);
    });
  });

  it('cancels the confirmed run once and never starts another regeneration', async () => {
    let resolveCancel;
    const pending = new Promise((resolve) => { resolveCancel = resolve; });
    const runId = 'b'.repeat(32);
    window.$.ajax = ({url, data}) => { calls.push({url, data}); return pending; };
    let cancelled = false;
    const events = [];
    client.on('started', (cancelling) => { events.push(['started', cancelling]); });
    client.on('stopping', () => { events.push(['stopping']); });
    client.on('settled', () => { events.push(['settled']); });
    client.on('cancelled', () => { cancelled = true; });
    const completion = client.cancel(runId);
    await client.cancel(runId);
    await client.start([]);
    expect(calls).to.deep.equal([{
      url: 'cancel', data: [{name: 'runId', value: runId}, {name: '_token', value: 'csrf'}],
    }]);
    expect(cancelled).to.equal(false);
    expect(events).to.deep.equal([['started', true], ['stopping']]);
    resolveCancel(state({runId, status: 'cancelled'}));
    await completion;
    expect(cancelled).to.equal(true);
    expect(calls).to.have.lengthOf(1);
    expect(client.isRunning()).to.equal(false);
    expect(events).to.deep.equal([['started', true], ['stopping'], ['settled']]);
  });

  [
    {operation: 'start', event: 'started', argument: []},
    {operation: 'cancel', event: 'started', argument: 'a'.repeat(32)},
    {operation: 'cancel', event: 'stopping', argument: 'a'.repeat(32)},
  ].forEach(({operation, event, argument}) => {
    it(`restores ${operation} state when the ${event} listener throws`, async () => {
      window.$.ajax = ({url}) => { calls.push(url); return Promise.resolve(state()); };
      client.on(event, () => { throw new Error('Listener failure'); });
      let failure;
      let settled = false;
      client.on('failed', (message) => { failure = message; });
      client.on('settled', () => { settled = true; });

      await client[operation](argument);

      expect(calls).to.deep.equal([]);
      expect(failure).to.equal('Listener failure');
      expect(settled).to.equal(true);
      expect(client.isRunning()).to.equal(false);
    });
  });

  [
    {label: 'another run', values: {runId: 'b'.repeat(32), status: 'cancelled'}},
    {label: 'an active run', values: {status: 'running'}},
  ].forEach(({label, values}) => {
    it(`does not report successful cancellation when the server returns ${label}`, async () => {
      window.$.ajax = ({url}) => { calls.push(url); return Promise.resolve(state(values)); };
      let cancelled = false;
      let failure;
      client.on('cancelled', () => { cancelled = true; });
      client.on('failed', (message) => { failure = message; });

      await client.cancel('a'.repeat(32));

      expect(calls).to.deep.equal(['cancel']);
      expect(cancelled).to.equal(false);
      expect(failure).to.equal('Localized network error');
      expect(client.isRunning()).to.equal(false);
    });
  });

  [403, 409, 410, 502].forEach((status) => {
    it(`reports cancellation HTTP ${status} without retrying or offering another cancellation`, async () => {
      let failure;
      let cancelled = false;
      let conflict = false;
      client.on('failed', (message) => { failure = message; });
      client.on('cancelled', () => { cancelled = true; });
      client.on('conflict', () => { conflict = true; });
      const responseJSON = {
        status: 'failed', errorCode: 1, errors: ['Localized cancellation error'], cancellableRunId: 'b'.repeat(32),
      };
      // eslint-disable-next-line prefer-promise-reject-errors
      window.$.ajax = ({url}) => { calls.push(url); return Promise.reject({status, responseJSON}); };
      await client.cancel('a'.repeat(32));
      expect(calls).to.deep.equal(['cancel']);
      expect(failure).to.equal('Localized cancellation error');
      expect(cancelled).to.equal(false);
      expect(conflict).to.equal(false);
      expect(client.isRunning()).to.equal(false);
    });
  });
});
