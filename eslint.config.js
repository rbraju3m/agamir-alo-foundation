import js from '@eslint/js';
import reactHooks from 'eslint-plugin-react-hooks';
import globals from 'globals';
import tseslint from 'typescript-eslint';

export default tseslint.config(
    { ignores: ['vendor', 'public', 'storage', 'bootstrap', 'node_modules'] },
    js.configs.recommended,
    ...tseslint.configs.recommended,
    {
        files: ['resources/js/**/*.{ts,tsx}'],
        languageOptions: { globals: globals.browser },
        plugins: { 'react-hooks': reactHooks },
        rules: reactHooks.configs.recommended.rules,
    },
    { files: ['*.js'], languageOptions: { globals: globals.node } },
    { files: ['workers/**/*.js'], languageOptions: { globals: { ...globals.node, ...globals.serviceworker } } },
    // Part of this script runs inside the pages that it takes pictures of.
    { files: ['scripts/*.mjs'], languageOptions: { globals: { ...globals.node, ...globals.browser } } },
);
