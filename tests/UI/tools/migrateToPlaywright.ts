import fs from 'fs';
import path from 'path';
// Development tool, never run with the tests
// eslint-disable-next-line import/no-extraneous-dependencies
import ts from 'typescript';

/**
 * Migrates UI test files from Mocha to the Playwright Test runner (https://github.com/PrestaShop/PrestaShop/issues/43747).
 *
 * Usage: npm run migrate:playwright -- [--common] <files or folders>
 *  - campaigns (default): Mocha interface and Chai assertions to `test` and the Playwright `expect`, scenario run in
 *    serial mode, pre/post-conditions of the common tests kept outside of it, Faker seeded per campaign;
 *  - common tests (`--common`): Mocha interface to the one of `utils/runner.ts`, usable by both runners.
 *
 * A file is left untouched when it uses something the script does not convert: the reason is printed, and the
 * file is migrated by hand. Run it again on a conflicting file, it only converts what is still on Mocha.
 */

type Edit = {
  start: number
  end: number
  text: string
}

type Mode = 'campaign' | 'common';

type ChainToken = {
  name: string
  args?: ts.NodeArray<ts.Expression>
}

const MOCHA_HOOKS: Record<string, string> = {
  before: 'test.beforeAll',
  after: 'test.afterAll',
  beforeEach: 'test.beforeEach',
  afterEach: 'test.afterEach',
};
const MOCHA_CALLS: string[] = ['describe', 'describe.skip', 'it', 'it.skip', ...Object.keys(MOCHA_HOOKS)];
const CHAI_FILLERS: string[] = ['to', 'be', 'been', 'is', 'that', 'which', 'and', 'has', 'have', 'with', 'at', 'of', 'same',
  'but', 'does', 'still', 'also'];
const CHAI_MATCHERS: Record<string, string> = {
  equal: 'toBe',
  equals: 'toBe',
  eq: 'toBe',
  eql: 'toEqual',
  contain: 'toContain',
  contains: 'toContain',
  include: 'toContain',
  includes: 'toContain',
  above: 'toBeGreaterThan',
  gt: 'toBeGreaterThan',
  greaterThan: 'toBeGreaterThan',
  least: 'toBeGreaterThanOrEqual',
  gte: 'toBeGreaterThanOrEqual',
  greaterThanOrEqual: 'toBeGreaterThanOrEqual',
  below: 'toBeLessThan',
  lt: 'toBeLessThan',
  lessThan: 'toBeLessThan',
  most: 'toBeLessThanOrEqual',
  lte: 'toBeLessThanOrEqual',
  lessThanOrEqual: 'toBeLessThanOrEqual',
  match: 'toMatch',
  matches: 'toMatch',
  lengthOf: 'toHaveLength',
  length: 'toHaveLength',
  property: 'toHaveProperty',
};
const CHAI_DEEP_MATCHERS: Record<string, string> = {
  toBe: 'toEqual',
  toContain: 'toContainEqual',
};
const CHAI_TERMINALS: Record<string, string> = {
  true: 'toBe(true)',
  false: 'toBe(false)',
  null: 'toBeNull()',
  undefined: 'toBeUndefined()',
};

class MigrationError extends Error {
  constructor(sourceFile: ts.SourceFile, node: ts.Node, reason: string) {
    const {line} = sourceFile.getLineAndCharacterOfPosition(node.getStart(sourceFile));
    super(`line ${line + 1}: ${reason} (${node.getText(sourceFile).split('\n')[0].slice(0, 80)})`);
  }
}

const parse = (fileName: string, content: string): ts.SourceFile => ts.createSourceFile(
  fileName,
  content,
  ts.ScriptTarget.Latest,
  true,
  ts.ScriptKind.TS,
);

const applyEdits = (content: string, edits: Edit[]): string => [...edits]
  .sort((a: Edit, b: Edit) => b.start - a.start)
  .reduce((text: string, edit: Edit) => text.slice(0, edit.start) + edit.text + text.slice(edit.end), content);

const getCalleeName = (call: ts.CallExpression): string | null => {
  const {expression} = call;

  if (ts.isIdentifier(expression)) {
    return expression.text;
  }
  if (ts.isPropertyAccessExpression(expression) && ts.isIdentifier(expression.expression)) {
    return `${expression.expression.text}.${expression.name.text}`;
  }

  return null;
};

const isMochaCall = (node: ts.Node): node is ts.CallExpression => ts.isCallExpression(node)
  && MOCHA_CALLS.includes(getCalleeName(node) ?? '');

const containsMochaCall = (node: ts.Node): boolean => isMochaCall(node) || !!ts.forEachChild(node, containsMochaCall);

const getIndent = (sourceFile: ts.SourceFile, node: ts.Node): string => {
  const {text} = sourceFile;
  const lineStart: number = text.lastIndexOf('\n', node.getStart(sourceFile) - 1) + 1;

  return text.slice(lineStart, node.getStart(sourceFile)).match(/^\s*/)?.[0] ?? '';
};

const indent = (text: string, spaces: string): string => text
  .split('\n')
  .map((line: string) => (line.trim() === '' ? '' : `${spaces}${line}`))
  .join('\n');

/**
 * `this` of a Mocha callback, i.e. not inside a nested regular function
 */
const getThisNodes = (callback: ts.FunctionLikeDeclaration): ts.ThisExpression[] => {
  const nodes: ts.ThisExpression[] = [];
  const visit = (node: ts.Node): void => {
    if (node.kind === ts.SyntaxKind.ThisKeyword) {
      nodes.push(node as ts.ThisExpression);
    }
    if (!ts.isFunctionDeclaration(node) && !ts.isFunctionExpression(node) && !ts.isMethodDeclaration(node)) {
      ts.forEachChild(node, visit);
    }
  };
  ts.forEachChild(callback.body!, visit);

  return nodes;
};

const getCallback = (call: ts.CallExpression): ts.ArrowFunction | ts.FunctionExpression | null => {
  const callback = call.arguments[call.arguments.length - 1];

  return callback && (ts.isArrowFunction(callback) || ts.isFunctionExpression(callback)) ? callback : null;
};

const isAsync = (callback: ts.FunctionLikeDeclaration): boolean => !!callback.modifiers
  ?.some((modifier) => modifier.kind === ts.SyntaxKind.AsyncKeyword);

/**
 * Replace the header of a callback (`async function ()` or `async () =>`) by an arrow function header
 */
const rewriteCallbackHeader = (
  sourceFile: ts.SourceFile,
  callback: ts.ArrowFunction | ts.FunctionExpression,
  params: string,
  keepAsync: boolean = true,
): Edit => {
  if (callback.parameters.length) {
    throw new MigrationError(sourceFile, callback, 'Mocha callback with parameters');
  }

  return {
    start: callback.getStart(sourceFile),
    end: callback.body.getStart(sourceFile),
    text: `${keepAsync && isAsync(callback) ? 'async ' : ''}(${params}) => `,
  };
};

/**
 * Edits for the `this` of a Mocha step or hook: returns whether the browser fixture is needed
 */
const rewriteThis = (
  sourceFile: ts.SourceFile,
  callback: ts.FunctionLikeDeclaration,
  mode: Mode,
  isHook: boolean,
  edits: Edit[],
): boolean => {
  let usesBrowser: boolean = false;

  getThisNodes(callback).forEach((thisNode: ts.ThisExpression) => {
    const {parent} = thisNode;

    if (ts.isPropertyAccessExpression(parent) && parent.expression === thisNode) {
      const property: string = parent.name.text;
      const isCalled: boolean = ts.isCallExpression(parent.parent) && parent.parent.expression === parent;

      if (property === 'browser' && (isHook || mode === 'campaign')) {
        usesBrowser = true;
        edits.push({start: parent.getStart(sourceFile), end: parent.getEnd(), text: 'browser'});
        return;
      }
      if (mode === 'campaign' && isCalled && property === 'skip') {
        edits.push({start: parent.getStart(sourceFile), end: parent.getEnd(), text: 'test.skip'});
        return;
      }
      if (mode === 'campaign' && isCalled && property === 'timeout') {
        edits.push({start: parent.getStart(sourceFile), end: parent.getEnd(), text: 'test.setTimeout'});
        return;
      }
      throw new MigrationError(sourceFile, parent, `\`this.${property}\` is not converted`);
    }

    if (!isHook && ts.isCallExpression(parent) && parent.arguments.includes(thisNode as ts.Expression)) {
      edits.push({
        start: thisNode.getStart(sourceFile),
        end: thisNode.getEnd(),
        text: mode === 'campaign' ? 'test.info()' : 'stepContext',
      });
      return;
    }
    throw new MigrationError(sourceFile, thisNode, '`this` is not converted');
  });

  return usesBrowser;
};

const rewriteMochaCall = (sourceFile: ts.SourceFile, call: ts.CallExpression, mode: Mode, edits: Edit[]): void => {
  const name: string = getCalleeName(call)!;
  const callback = getCallback(call);

  if (name === 'describe' || name === 'describe.skip') {
    if (mode === 'campaign') {
      edits.push({start: call.expression.getStart(sourceFile), end: call.expression.getEnd(), text: `test.${name}`});
    }
    if (callback) {
      if (ts.isFunctionExpression(callback) && getThisNodes(callback).length) {
        throw new MigrationError(sourceFile, callback, '`this` in a describe block');
      }
      if (isAsync(callback) || ts.isFunctionExpression(callback)) {
        edits.push(rewriteCallbackHeader(sourceFile, callback, '', false));
      }
    }
    return;
  }

  const isHook: boolean = Object.keys(MOCHA_HOOKS).includes(name);

  if (mode === 'common' && !['it', 'before', 'after'].includes(name)) {
    throw new MigrationError(sourceFile, call, `\`${name}\` is not available in utils/runner.ts`);
  }
  if (mode === 'campaign') {
    edits.push({
      start: call.expression.getStart(sourceFile),
      end: call.expression.getEnd(),
      text: isHook ? MOCHA_HOOKS[name] : name.replace(/^it/, 'test'),
    });
  }
  if (!callback) {
    return;
  }

  const thisEdits: Edit[] = [];
  const usesBrowser: boolean = rewriteThis(sourceFile, callback, mode, isHook, thisEdits);
  const usesStepContext: boolean = mode === 'common' && thisEdits.some((edit: Edit) => edit.text === 'stepContext');

  edits.push(...thisEdits);
  if (ts.isFunctionExpression(callback) || usesBrowser) {
    edits.push(rewriteCallbackHeader(
      sourceFile,
      callback,
      // eslint-disable-next-line no-nested-ternary
      usesBrowser ? '{browser}' : (usesStepContext ? 'stepContext' : ''),
    ));
  }
};

/**
 * Tokens of a Chai chain, from `expect(...)` to its last property or call
 */
const getChaiChain = (expectCall: ts.CallExpression): {tokens: ChainToken[], end: ts.Node} => {
  const tokens: ChainToken[] = [];
  let current: ts.Node = expectCall;

  for (;;) {
    const {parent} = current;

    if (ts.isPropertyAccessExpression(parent) && parent.expression === current) {
      tokens.push({name: parent.name.text});
      current = parent;
    } else if (ts.isCallExpression(parent) && parent.expression === current && tokens.length) {
      tokens[tokens.length - 1].args = parent.arguments;
      current = parent;
    } else {
      return {tokens, end: current};
    }
  }
};

const rewriteChaiAssertion = (sourceFile: ts.SourceFile, expectCall: ts.CallExpression, edits: Edit[]): void => {
  const {tokens, end} = getChaiChain(expectCall);
  const expectText: string = expectCall.getText(sourceFile);
  const [actual] = expectCall.arguments;
  const actualText: string = actual.getText(sourceFile);
  const messageText: string = expectCall.arguments[1] ? `, ${expectCall.arguments[1].getText(sourceFile)}` : '';
  const assertions: string[] = [];
  let negate: boolean = false;
  let deep: boolean = false;
  let include: boolean = false;

  const argsText = (args: ts.NodeArray<ts.Expression>): string => args.map((arg) => arg.getText(sourceFile)).join(', ');
  const fail = (reason: string): never => {
    throw new MigrationError(sourceFile, end, reason);
  };

  tokens.forEach((token: ChainToken, index: number) => {
    const isLast: boolean = index === tokens.length - 1;
    const not: string = negate ? '.not' : '';

    if (CHAI_FILLERS.includes(token.name) && !token.args) {
      return;
    }
    if (token.name === 'not' && !token.args) {
      negate = !negate;
      return;
    }
    if (token.name === 'deep' && !token.args) {
      deep = true;
      return;
    }
    if (['include', 'includes', 'contain', 'contains'].includes(token.name) && !token.args) {
      include = true;
      return;
    }
    if (token.args && token.name === 'members' && include && !deep) {
      assertions.push(`${expectText}${not}.toEqual(expect.arrayContaining(${argsText(token.args)}))`);
    } else if (token.args && CHAI_MATCHERS[token.name] && !include) {
      let matcher: string = CHAI_MATCHERS[token.name];

      if (deep && matcher !== 'toEqual') {
        matcher = CHAI_DEEP_MATCHERS[matcher] ?? fail(`\`deep.${token.name}\` is not converted`);
      }
      assertions.push(`${expectText}${not}.${matcher}(${argsText(token.args)})`);
    } else if (token.args && (token.name === 'a' || token.name === 'an') && ts.isStringLiteral(token.args[0])) {
      const type: string = token.args[0].text;

      if (type === 'array') {
        assertions.push(`expect(Array.isArray(${actualText})${messageText}).toBe(${!negate})`);
      } else if (['string', 'number', 'boolean', 'object', 'function', 'undefined'].includes(type)) {
        assertions.push(`expect(typeof ${actualText}${messageText})${not}.toBe('${type}')`);
      } else {
        fail(`\`${token.name}('${type}')\` is not converted`);
      }
    } else if (token.args && (token.name === 'startWith' || token.name === 'endWith')) {
      const method: string = token.name === 'startWith' ? 'startsWith' : 'endsWith';
      assertions.push(`expect(${actualText}.${method}(${argsText(token.args)})${messageText}).toBe(${!negate})`);
    } else if (!token.args && CHAI_TERMINALS[token.name] && isLast) {
      assertions.push(`${expectText}${not}.${CHAI_TERMINALS[token.name]}`);
    } else {
      fail(`\`.${token.name}\` is not converted`);
    }
    negate = false;
    deep = false;
    include = false;
  });

  if (assertions.length === 0) {
    fail('Chai assertion without assertion');
  }
  if (assertions.length === 1) {
    edits.push({start: expectCall.getStart(sourceFile), end: end.getEnd(), text: assertions[0]});
    return;
  }
  // Chained assertions: one statement each, when the value can be evaluated several times
  if (!ts.isExpressionStatement(end.parent) || !(ts.isIdentifier(actual) || ts.isPropertyAccessExpression(actual))) {
    fail('chained Chai assertions on an expression');
  }
  edits.push({
    start: end.parent.getStart(sourceFile),
    end: end.parent.getEnd(),
    text: assertions.join(`;\n${getIndent(sourceFile, end.parent)}`).concat(';'),
  });
};

const getImports = (sourceFile: ts.SourceFile): ts.ImportDeclaration[] => sourceFile.statements
  .filter((statement): statement is ts.ImportDeclaration => ts.isImportDeclaration(statement));

const getModuleName = (declaration: ts.ImportDeclaration): string => (declaration.moduleSpecifier as ts.StringLiteral).text;

const getImportedNames = (sourceFile: ts.SourceFile, modulePrefix: string): string[] => getImports(sourceFile)
  .filter((declaration) => getModuleName(declaration).startsWith(modulePrefix))
  .flatMap((declaration) => {
    const bindings = declaration.importClause?.namedBindings;
    const names: string[] = bindings && ts.isNamedImports(bindings) ? bindings.elements.map((element) => element.name.text) : [];

    return declaration.importClause?.name ? [declaration.importClause.name.text, ...names] : names;
  });

const getLineRange = (sourceFile: ts.SourceFile, node: ts.Node): {start: number, end: number} => {
  const {text} = sourceFile;
  const end: number = text.indexOf('\n', node.getEnd());

  return {start: text.lastIndexOf('\n', node.getStart(sourceFile) - 1) + 1, end: end === -1 ? text.length : end + 1};
};

/**
 * First pass: Mocha interface, Chai assertions, imports and Faker seed
 */
const migrateCalls = (sourceFile: ts.SourceFile, mode: Mode): string => {
  const edits: Edit[] = [];
  const visit = (node: ts.Node): void => {
    if (isMochaCall(node)) {
      rewriteMochaCall(sourceFile, node, mode, edits);
    } else if (mode === 'campaign' && ts.isCallExpression(node) && ts.isIdentifier(node.expression)
      && node.expression.text === 'expect') {
      rewriteChaiAssertion(sourceFile, node, edits);
    }
    ts.forEachChild(node, visit);
  };
  ts.forEachChild(sourceFile, visit);

  const imports: ts.ImportDeclaration[] = getImports(sourceFile);
  const lastImport: ts.ImportDeclaration = imports[imports.length - 1];
  const testContextImport = imports.find((declaration) => getModuleName(declaration) === '@utils/testContext');

  if (mode === 'common') {
    const used: string[] = ['after', 'before', 'describe', 'it']
      .filter((name: string) => new RegExp(`^\\s*${name}\\(`, 'm').test(sourceFile.text));
    edits.push({
      start: getLineRange(sourceFile, lastImport).end,
      end: getLineRange(sourceFile, lastImport).end,
      text: `import {\n  ${used.join(',\n  ')},\n} from '@utils/runner';\n`,
    });

    return applyEdits(sourceFile.text, edits);
  }

  const usesExpect: boolean = /\bexpect\(/.test(sourceFile.text);
  let playwrightImport: string = `import {${usesExpect ? 'expect, ' : ''}test} from '@playwright/test';\n`;
  const chaiImports = imports.filter((declaration) => ['chai', 'chai-string'].includes(getModuleName(declaration)));

  chaiImports.forEach((declaration) => {
    const bindings = declaration.importClause?.namedBindings;

    if (declaration.importClause?.name || !bindings || !ts.isNamedImports(bindings)
      || bindings.elements.some((element) => element.name.text !== 'expect')) {
      throw new MigrationError(sourceFile, declaration, 'Chai import other than `expect`');
    }
  });

  // Playwright restarts the worker after a failure: a seeded Faker gives the post-conditions the same data
  const baseContext = sourceFile.statements.find((statement) => ts.isVariableStatement(statement)
    && statement.declarationList.declarations.some((declaration) => declaration.name.getText(sourceFile) === 'baseContext'));

  if (baseContext && /\b(Faker[A-Z]\w*|faker|fakerFR)\b/.test(sourceFile.text)) {
    const seedImport: string = 'import seedFaker from \'@utils/faker\';\n';

    edits.push({start: baseContext.getEnd(), end: baseContext.getEnd(), text: '\nseedFaker(baseContext);'});
    if (testContextImport) {
      const {start} = getLineRange(sourceFile, testContextImport);
      edits.push({start, end: start, text: seedImport});
    } else {
      playwrightImport = seedImport + playwrightImport;
    }
  }

  chaiImports.forEach((declaration, index: number) => {
    edits.push({...getLineRange(sourceFile, declaration), text: index === 0 ? playwrightImport : ''});
  });
  if (!chaiImports.length) {
    const {end} = getLineRange(sourceFile, lastImport);
    edits.push({start: end, end, text: playwrightImport});
  }

  return applyEdits(sourceFile.text, edits);
};

/**
 * Second pass (campaigns): serial mode for the scenario, common tests of pre/post-conditions kept outside of it
 */
const migrateStructure = (sourceFile: ts.SourceFile, warnings: string[]): string => {
  const edits: Edit[] = [];
  const commonTests: string[] = getImportedNames(sourceFile, '@commonTests/');
  const isTestDescribe = (call: ts.CallExpression): boolean => ['test.describe', 'test.describe.skip']
    .includes(call.expression.getText(sourceFile));
  const isHookCall = (statement: ts.Statement): boolean => ts.isExpressionStatement(statement)
    && ts.isCallExpression(statement.expression)
    && Object.values(MOCHA_HOOKS).includes(statement.expression.expression.getText(sourceFile));
  const isCommonTest = (statement: ts.Statement): boolean => ts.isExpressionStatement(statement)
    && ts.isCallExpression(statement.expression) && ts.isIdentifier(statement.expression.expression)
    && commonTests.includes(statement.expression.expression.text);
  const isScenario = (statement: ts.Statement): boolean => !isHookCall(statement) && !isCommonTest(statement)
    && /\btest(\.describe|\.skip)?\(/.test(statement.getText(sourceFile));

  sourceFile.statements.forEach((statement) => {
    if (!ts.isExpressionStatement(statement) || !ts.isCallExpression(statement.expression)
      || !isTestDescribe(statement.expression)) {
      return;
    }
    const callback = getCallback(statement.expression);

    if (!callback || !ts.isBlock(callback.body) || /test\.describe\.configure\(/.test(callback.body.getText(sourceFile))) {
      return;
    }
    const statements: ts.Statement[] = [...callback.body.statements];
    const first: number = statements.findIndex(isScenario);
    const last: number = statements.length - 1 - [...statements].reverse().findIndex(isScenario);

    if (first === -1) {
      return;
    }
    const childIndent: string = getIndent(sourceFile, statements[0]);

    if (!statements.some(isCommonTest)) {
      edits.push({
        start: statements[0].getStart(sourceFile),
        end: statements[0].getStart(sourceFile),
        text: `test.describe.configure({mode: 'serial'});\n\n${childIndent}`,
      });
      return;
    }

    const hooks: ts.Statement[] = statements.filter(isHookCall);
    const scenario: ts.Statement[] = statements.slice(first, last + 1).filter((item) => !isHookCall(item));
    const fullText = (item: ts.Statement): string => sourceFile.text.slice(item.getFullStart(), item.getEnd())
      .replace(/^\n+/, '');

    if (scenario.some(isCommonTest)) {
      warnings.push(`common tests inside the scenario (line ${
        sourceFile.getLineAndCharacterOfPosition(scenario.find(isCommonTest)!.getStart(sourceFile)).line + 1
      }): they are skipped when a previous step fails`);
    }
    hooks.filter((hook) => statements.indexOf(hook) < first || statements.indexOf(hook) > last)
      .forEach((hook) => edits.push({start: hook.getFullStart(), end: hook.getEnd(), text: ''}));

    const body: string = [
      `${childIndent}  test.describe.configure({mode: 'serial'});`,
      ...hooks.map((hook) => indent(fullText(hook), '  ')),
      ...scenario.map((item) => indent(fullText(item), '  ')),
    ].join('\n\n');

    edits.push({
      start: statements[first].getFullStart(),
      end: statements[last].getEnd(),
      text: `\n\n${childIndent}test.describe(() => {\n${body}\n${childIndent}});`,
    });
  });

  return applyEdits(sourceFile.text, edits).replace(/\n{3,}/g, '\n\n');
};

const migrateFile = (file: string, mode: Mode): {content: string | null, warnings: string[]} => {
  const content: string = fs.readFileSync(file).toString();
  const sourceFile: ts.SourceFile = parse(file, content);
  const warnings: string[] = [];

  if (mode === 'common' ? getImportedNames(sourceFile, '@utils/runner').length
    : getImportedNames(sourceFile, '@playwright/test').length) {
    return {content: null, warnings: ['already migrated']};
  }
  if (!containsMochaCall(sourceFile)) {
    return {content: null, warnings: ['no Mocha block']};
  }

  const migrated: string = migrateCalls(sourceFile, mode);

  return {
    content: mode === 'campaign' ? migrateStructure(parse(file, migrated), warnings) : migrated,
    warnings,
  };
};

const listFiles = (target: string): string[] => (fs.statSync(target).isDirectory()
  ? fs.readdirSync(target).sort().flatMap((entry: string) => listFiles(path.join(target, entry)))
  : [target].filter((file: string) => file.endsWith('.ts')));

const args: string[] = process.argv.slice(2);
const mode: Mode = args.includes('--common') ? 'common' : 'campaign';
const files: string[] = args.filter((arg: string) => !arg.startsWith('--')).flatMap(listFiles);
let failures: number = 0;

if (files.length === 0) {
  console.error('Usage: npm run migrate:playwright -- [--common] <files or folders>');
  process.exit(1);
}

files.forEach((file: string) => {
  try {
    const {content, warnings} = migrateFile(file, mode);

    if (content !== null) {
      fs.writeFileSync(file, content);
      console.log(`Migrated: ${file}`);
    } else {
      console.log(`Skipped: ${file} (${warnings.join(', ')})`);
      return;
    }
    warnings.forEach((warning: string) => console.warn(`  Check: ${warning}`));
  } catch (error) {
    failures += 1;
    console.error(`Not migrated: ${file}\n  ${(error as Error).message}`);
  }
});

process.exit(failures ? 1 : 0);
