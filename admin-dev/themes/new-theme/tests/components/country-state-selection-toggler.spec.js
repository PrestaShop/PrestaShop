/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */
const {expect} = require('chai');
const {JSDOM} = require('jsdom');
const createJQuery = require('jquery');

describe('CountryStateSelectionToggler', () => {
  let dom;
  let $;
  let CountryStateSelectionToggler;
  let originalGet;
  let originalWindow;
  let requests;

  before(() => {
    originalWindow = global.window;
    dom = new JSDOM('<!doctype html><html><body></body></html>');
    $ = createJQuery(dom.window);
    global.window = dom.window;
    dom.window.$ = $;
    CountryStateSelectionToggler = require('../../js/components/country-state-selection-toggler').default;
    originalGet = $.get;
  });

  beforeEach(() => {
    dom.window.document.body.innerHTML = `
      <select id="country" data-states-url="/country-states">
        <option value="1" selected>United States</option>
        <option value="2">Canada</option>
      </select>
      <div id="state-block">
        <select id="state">
          <option value="1" selected>Alabama</option>
          <option value="2">Alaska</option>
        </select>
      </div>
    `;
    requests = [];
    $.get = ({data}) => new Promise((resolve) => {
      requests.push({countryId: data.id_country, resolve});
    });
  });

  afterEach(() => {
    $.get = originalGet;
  });

  after(() => {
    if (originalWindow === undefined) {
      delete global.window;
    } else {
      global.window = originalWindow;
    }
    dom.window.close();
  });

  it('keeps a state selected while its options are loading', async () => {
    new CountryStateSelectionToggler('#country', '#state', '#state-block');
    expect(requests).to.have.length(1);

    $('#state').val('2'); // The user chooses Alaska while the request is pending.
    requests[0].resolve({states: {Alabama: 1, Alaska: 2}});
    await Promise.resolve();

    expect($('#state').val()).to.equal('2');
  });

  it('ignores an older country response after a newer one has loaded', async () => {
    new CountryStateSelectionToggler('#country', '#state', '#state-block');
    $('#country').val('2').trigger('change');
    expect(requests.map(({countryId}) => countryId)).to.eql(['1', '2']);

    requests[1].resolve({states: {Ontario: 12, Quebec: 11}});
    await Promise.resolve();
    expect($('#state option').map((_, option) => option.textContent).get()).to.eql(['Ontario', 'Quebec']);

    requests[0].resolve({states: {Alabama: 1, Alaska: 2}});
    await Promise.resolve();

    expect($('#state option').map((_, option) => option.textContent).get()).to.eql(['Ontario', 'Quebec']);
  });

  it('retains the original state when the user does not change it', async () => {
    new CountryStateSelectionToggler('#country', '#state', '#state-block');
    requests[0].resolve({states: {Alabama: 1, Alaska: 2}});
    await Promise.resolve();

    expect($('#state').val()).to.equal('1');
  });
});
