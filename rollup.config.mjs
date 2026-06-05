import typescript from '@rollup/plugin-typescript';
import resolve from '@rollup/plugin-node-resolve';
import commonjs from '@rollup/plugin-commonjs';
import replace from '@rollup/plugin-replace';

/**
 * Rollup configuration for Kanban Board and Ticketboard assets.
 *
 * CSS is compiled separately via `npm run build:css` using the Sass CLI
 * to guarantee a stable output filename.
 */
export default [
  {
    input: 'client/kanban/src/kanban.ts',
    output: {
      file: 'client/kanban/dist/kanban.js',
      format: 'iife',
    },
    plugins: [
      typescript({
        tsconfig: './tsconfig.json',
      }),
    ],
  },
  {
    input: 'client/ticketboard/src/index.tsx',
    output: {
      file: 'client/ticketboard/dist/ticketboard.js',
      format: 'iife',
    },
    plugins: [
      replace({
        'process.env.NODE_ENV': JSON.stringify('production'),
        preventAssignment: true,
      }),
      resolve({
        extensions: ['.ts', '.tsx', '.js', '.jsx'],
      }),
      commonjs(),
      typescript({
        tsconfig: './tsconfig.json',
      }),
    ],
  },
];

