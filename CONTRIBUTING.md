# Contributing to Tilty 3D

Welcome, and thanks for stopping by. Tilty 3D is a phone-first board CRM for small teams, and every bit of feedback helps make it friendlier for the people who use it every day.

## Ways to help

You don't need to write code to help. All of these are welcome:

- **Report a bug.** Use the [Bug report](https://github.com/zazsbrain/tilty-3d/issues/new?template=bug_report.yml) form. Tell us what happened, the steps to see it, where you ran it and which device and browser you used.
- **Suggest a feature.** Use the [Feature idea](https://github.com/zazsbrain/tilty-3d/issues/new?template=feature_request.yml) form. Tell us the problem you'd like solved and how you'd use the idea.
- **Share how you use it.** Use the [Share how you use it](https://github.com/zazsbrain/tilty-3d/issues/new?template=show_your_setup.yml) form to show what you track and how your workflow goes.
- **Fix the docs.** Spotted a typo, a confusing step or a broken link in the README? Open an issue or send a pull request.
- **Send code.** Small, focused pull requests are easiest to review. For a bigger change, please open a Feature idea first so we can agree on the direction before you spend time building it.

New here? [Try the live demo](https://tilty3d.askzaz.com). It needs no password and uses made-up data that resets every night.

## Testing locally

1. Clone the repo, then set a password (see step 3 of the README's install section) and put it in `config.php`.
2. Run the one-line local setup, which uses PHP's built-in server:

   ```bash
   cp config.example.php config.php && php tools/seed_demo.php && php -S 127.0.0.1:8000 -t public
   ```

3. Open http://127.0.0.1:8000, then run the tests: `bash tests/smoke_test.sh care-placement && bash tests/smoke_test.sh rainbow-sales`.

Please check your change on a phone or iPad size as well as on a desktop.

## Keeping it safe and private

- Keep changes small and focused on one thing, and describe what you changed and why.
- Never commit `config.php`, anything in `data/`, passwords, keys, real phone numbers or real people's details. The included `.gitignore` already skips `config.php` and `data/`.
- Before sharing a fork, run `bash tools/scrub_check.sh` to catch private details.
- Use made-up demo data in screenshots and bug reports.
- Report security problems privately with a security advisory, not a public issue. See [SECURITY.md](SECURITY.md).

## License

Tilty 3D is released under the [MIT License](LICENSE). By contributing, you agree that your contribution is released under the same license.

Thanks for helping. We're glad you're here.
