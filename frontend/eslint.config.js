import js from '@eslint/js';
import pluginQuery from '@tanstack/eslint-plugin-query';
import prettier from 'eslint-config-prettier';
import reactHooks from 'eslint-plugin-react-hooks';
import { reactRefresh } from 'eslint-plugin-react-refresh';
import { defineConfig, globalIgnores } from 'eslint/config';
import globals from 'globals';
import tseslint from 'typescript-eslint';

const noRawHtml = {
  message:
    'Raw HTML can run scripts written by other users. Render text or Markdown instead.',
};

const useApiClient = {
  message: 'Use the client in src/api, which handles CSRF and errors.',
};

export default defineConfig([
  globalIgnores(['dist', 'coverage']),
  js.configs.recommended,
  {
    files: ['**/*.{ts,tsx}'],
    extends: [tseslint.configs.recommendedTypeChecked],
    languageOptions: {
      parserOptions: {
        projectService: true,
        tsconfigRootDir: import.meta.dirname,
      },
    },
  },
  {
    files: ['src/**/*.{ts,tsx}'],
    extends: [
      reactHooks.configs.flat.recommended,
      reactRefresh.configs.vite(),
      pluginQuery.configs['flat/recommended'],
    ],
    languageOptions: { globals: globals.browser },
    rules: {
      // Covers the JSX attribute, spread objects and createElement props.
      'no-restricted-syntax': [
        'error',
        {
          selector:
            ':matches(JSXIdentifier, Identifier)[name="dangerouslySetInnerHTML"]',
          ...noRawHtml,
        },
        {
          selector: 'Literal[value="dangerouslySetInnerHTML"]',
          ...noRawHtml,
        },
      ],
    },
  },
  {
    // Separate rules on purpose: setting no-restricted-syntax again would
    // replace the ban on raw HTML above.
    files: ['src/**/*.{ts,tsx}'],
    ignores: ['src/api/**'],
    rules: {
      'no-restricted-globals': ['error', { name: 'fetch', ...useApiClient }],
      'no-restricted-properties': [
        'error',
        { object: 'window', property: 'fetch', ...useApiClient },
        { object: 'globalThis', property: 'fetch', ...useApiClient },
      ],
    },
  },
  prettier,
]);
