import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import ts from 'typescript'
import { parse as parseTemplate, NodeTypes } from '@vue/compiler-dom'
import { parse as parseSfc } from '@vue/compiler-sfc'

const projectRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const sourceRoot = path.join(projectRoot, 'src')
const catalogPath = path.join(sourceRoot, 'i18n', 'messages', 'en.json')
const rawCatalog = fs.readFileSync(catalogPath, 'utf8')
const messages = JSON.parse(rawCatalog)
const errors = []
const translatableAttributes = new Set(['alt', 'aria-label', 'placeholder', 'title'])

function sourceFiles(directory) {
  return fs.readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const target = path.join(directory, entry.name)
    if (entry.isDirectory()) return entry.name === '__tests__' ? [] : sourceFiles(target)
    return /\.(ts|vue)$/.test(entry.name) && !entry.name.endsWith('.spec.ts') ? [target] : []
  })
}

function relative(file) {
  return path.relative(projectRoot, file).replaceAll('\\', '/')
}

function normalize(value) {
  return value.replace(/\s+/g, ' ').trim()
}

function placeholders(value) {
  return [...value.matchAll(/\{([A-Za-z0-9_]+)\}/g)].map((match) => match[1]).sort()
}

function isCssClassList(value) {
  const tokens = value.trim().split(/\s+/)
  return (
    tokens.length > 1 &&
    tokens.every(
      (token) => /[-:[\]/]/.test(token) || /^(flex|grid|block|hidden|relative)$/.test(token),
    )
  )
}

function recordDuplicateKeys() {
  const seen = new Set()
  for (const match of rawCatalog.matchAll(/"((?:\\.|[^"\\])*)"\s*:/g)) {
    const key = JSON.parse(`"${match[1]}"`)
    if (seen.has(key)) errors.push(`Duplicate catalog key: ${JSON.stringify(key)}`)
    seen.add(key)
  }
}

function validateCatalog() {
  for (const [key, value] of Object.entries(messages)) {
    if (typeof value !== 'string' || !value.trim()) {
      errors.push(`English message is empty: ${JSON.stringify(key)}`)
      continue
    }
    if (JSON.stringify(placeholders(key)) !== JSON.stringify(placeholders(value))) {
      errors.push(`Placeholder mismatch for ${JSON.stringify(key)}: ${JSON.stringify(value)}`)
    }
  }
}

function validateTranslationReferences(file, source) {
  const matcher = /(?:\$t|\btranslate|\bt)\(\s*(['"])((?:\\.|(?!\1)[\s\S])*?)\1/g
  for (const match of source.matchAll(matcher)) {
    const key = match[2].replace(/\\(['"\\])/g, '$1')
    if (!Object.prototype.hasOwnProperty.call(messages, key)) {
      errors.push(`${relative(file)} references missing key ${JSON.stringify(key)}`)
    }
  }
}

function validateScriptLiterals(file, source, scriptKind = ts.ScriptKind.TS) {
  const sourceFile = ts.createSourceFile(file, source, ts.ScriptTarget.Latest, true, scriptKind)

  function visit(node) {
    if (ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node)) {
      const value = normalize(node.text)
      const isImport =
        ts.isImportDeclaration(node.parent) ||
        ts.isExportDeclaration(node.parent) ||
        ts.isExternalModuleReference(node.parent)
      const resemblesCopy = /\p{L}/u.test(value) && (/\s/.test(value) || /[čšžČŠŽ]/.test(value))

      if (
        value &&
        resemblesCopy &&
        !isImport &&
        !/^[#.]/.test(value) &&
        !isCssClassList(value) &&
        !Object.prototype.hasOwnProperty.call(messages, value)
      ) {
        errors.push(`${relative(file)} contains uncatalogued script copy ${JSON.stringify(value)}`)
      }
    }
    ts.forEachChild(node, visit)
  }

  visit(sourceFile)
}

function expressionStringLiterals(source) {
  return [...source.matchAll(/(['"])((?:\\.|(?!\1).)*)\1/g)].map((match) =>
    match[2].replace(/\\(['"\\])/g, '$1'),
  )
}

function translatedExpressionKeys(expression) {
  const sourceFile = ts.createSourceFile(
    'template-expression.ts',
    'const __translated = (' + expression + ')',
    ts.ScriptTarget.Latest,
    true,
    ts.ScriptKind.TS,
  )
  const keys = new Set()

  function collectBranches(node) {
    if (ts.isStringLiteral(node) || ts.isNoSubstitutionTemplateLiteral(node)) {
      keys.add(node.text)
      return
    }
    if (
      ts.isParenthesizedExpression(node) ||
      ts.isAsExpression(node) ||
      ts.isTypeAssertionExpression(node) ||
      ts.isNonNullExpression(node)
    ) {
      collectBranches(node.expression)
      return
    }
    if (ts.isConditionalExpression(node)) {
      collectBranches(node.whenTrue)
      collectBranches(node.whenFalse)
      return
    }
    if (
      ts.isBinaryExpression(node) &&
      [ts.SyntaxKind.BarBarToken, ts.SyntaxKind.QuestionQuestionToken].includes(
        node.operatorToken.kind,
      )
    ) {
      collectBranches(node.left)
      collectBranches(node.right)
    }
  }

  function visit(node) {
    if (ts.isCallExpression(node)) {
      const callee = node.expression.getText(sourceFile)
      if ((callee === '$t' || callee === 't') && node.arguments[0]) {
        collectBranches(node.arguments[0])
      }
    }
    ts.forEachChild(node, visit)
  }

  visit(sourceFile)
  return [...keys].filter((key) => /\p{L}/u.test(key))
}

function validateTemplate(file, template) {
  const ast = parseTemplate(template, { comments: true })

  function visit(node) {
    if (node.type === NodeTypes.TEXT) {
      const value = normalize(node.content)
      if (/\p{L}/u.test(value)) {
        errors.push(`${relative(file)} contains raw template text ${JSON.stringify(value)}`)
      }
    }

    if (node.type === NodeTypes.INTERPOLATION) {
      const expression = node.content.content
      const translated = /(?:\$t|\bt)\s*\(/.test(expression)
      for (const key of translatedExpressionKeys(expression)) {
        if (!Object.prototype.hasOwnProperty.call(messages, key)) {
          errors.push(relative(file) + ' references missing key ' + JSON.stringify(key))
        }
      }
      for (const value of expressionStringLiterals(expression)) {
        if (Object.prototype.hasOwnProperty.call(messages, value) && !translated) {
          errors.push(
            `${relative(file)} renders catalog key without translation: ${JSON.stringify(value)}`,
          )
        }
      }
    }

    if ('props' in node && Array.isArray(node.props)) {
      for (const property of node.props) {
        if (property.type === NodeTypes.DIRECTIVE && property.exp?.content) {
          for (const key of translatedExpressionKeys(property.exp.content)) {
            if (!Object.prototype.hasOwnProperty.call(messages, key)) {
              errors.push(relative(file) + ' references missing key ' + JSON.stringify(key))
            }
          }
        }
        if (
          property.type === NodeTypes.ATTRIBUTE &&
          property.value &&
          translatableAttributes.has(property.name) &&
          /\p{L}/u.test(property.value.content)
        ) {
          errors.push(
            `${relative(file)} contains raw ${property.name} ${JSON.stringify(property.value.content)}`,
          )
        }
      }
    }

    if ('children' in node && Array.isArray(node.children)) node.children.forEach(visit)
    if ('props' in node && Array.isArray(node.props)) node.props.forEach(visit)
  }

  visit(ast)
}

recordDuplicateKeys()
validateCatalog()

for (const file of sourceFiles(sourceRoot)) {
  const source = fs.readFileSync(file, 'utf8')
  validateTranslationReferences(file, source)

  if (file.endsWith('.vue')) {
    const { descriptor } = parseSfc(source, { filename: file })
    if (descriptor.template) validateTemplate(file, descriptor.template.content)
    if (descriptor.script) validateScriptLiterals(file, descriptor.script.content)
    if (descriptor.scriptSetup) validateScriptLiterals(file, descriptor.scriptSetup.content)
  } else {
    validateScriptLiterals(file, source)
  }
}

if (errors.length) {
  process.stderr.write(`i18n check failed with ${errors.length} issue(s):\n`)
  errors.forEach((error) => process.stderr.write(`- ${error}\n`))
  process.exit(1)
}

process.stdout.write(
  `i18n check passed: ${Object.keys(messages).length} Slovenian/English keys, no duplicates or raw UI literals.\n`,
)
