// Rules of ESLint itself, without plugins. Optional: ESLint is not a dependency of the project.
export default [
	{
		files: [ 'assets/**/*.js', 'includes/**/*.js' ],
		languageOptions: {
			ecmaVersion: 2017,
			sourceType: 'script',
			globals: {
				document: 'readonly',
				URL: 'readonly',
				window: 'readonly',
				wp: 'readonly',
			},
		},
		rules: {
			eqeqeq: 'error',
			'no-eval': 'error',
			'no-implied-eval': 'error',
			'no-new-func': 'error',
			'no-redeclare': 'error',
			'no-shadow': 'error',
			'no-undef': 'error',
			'no-unreachable': 'error',
			'no-unused-vars': 'error',
			strict: [ 'error', 'function' ],
		},
	},
];
