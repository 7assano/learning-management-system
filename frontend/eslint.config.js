import js from '@eslint/js';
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
    extends: [reactHooks.configs.flat.recommended, reactRefresh.configs.vite()],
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
  prettier,
]);
