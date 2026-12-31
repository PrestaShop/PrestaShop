/**
 * For the full copyright and license information, please view the
 * docs/licenses/LICENSE.txt file that was distributed with this source code.
 */

export type SuggestionsCallback = (results: any[]) => void;

export type SuggestionsSource = (
  query: string,
  syncResults: SuggestionsCallback,
  asyncResults?: SuggestionsCallback,
) => void;

/**
 * Wraps a typeahead source so that it returns at most `limit` suggestions per search.
 *
 * typeahead.js 0.11 has its own limit option, but it subtracts the number of asynchronous results from the limit
 * before slicing them: with a limit of 30 only 12 of 18 results are displayed.
 */
export default function limitSuggestions(source: SuggestionsSource, limit: number): SuggestionsSource {
  return (query, syncResults, asyncResults) => {
    let remaining = limit;

    const limitResults = (callback?: SuggestionsCallback): SuggestionsCallback => (results) => {
      const limitedResults = (results || []).slice(0, remaining);
      remaining -= limitedResults.length;

      if (callback) {
        callback(limitedResults);
      }
    };

    source(query, limitResults(syncResults), limitResults(asyncResults));
  };
}
