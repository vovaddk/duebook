import js from '@eslint/js';
import jsxA11y from 'eslint-plugin-jsx-a11y';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import tseslint from 'typescript-eslint';

export default tseslint.config(
    {
        ignores: [
            'vendor',
            'public',
            'storage',
            'bootstrap',
            'resources/js/actions',
            'resources/js/routes',
            'resources/js/wayfinder',
            'playwright-report',
            'test-results',
        ],
    },
    js.configs.recommended,
    ...tseslint.configs.recommendedTypeChecked,
    jsxA11y.flatConfigs.recommended,
    reactHooks.configs.flat.recommended,
    {
        languageOptions: {
            globals: { ...globals.browser },
            parserOptions: {
                projectService: { allowDefaultProject: ['eslint.config.js', 'e2e/serve.mjs'] },
                tsconfigRootDir: import.meta.dirname,
            },
        },
        rules: {
            // A wide table must be reachable by keyboard to be scrolled.
            'jsx-a11y/no-noninteractive-tabindex': ['error', { roles: ['region'], tags: [] }],
            '@typescript-eslint/no-misused-promises': ['error', { checksVoidReturn: { attributes: false } }],
        },
    },
    { files: ['eslint.config.js'], ...tseslint.configs.disableTypeChecked },
);
