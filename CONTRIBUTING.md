# Contributing to Social Watermark Pro

Thanks for your interest in contributing!

- Development requirements: PHP 7.4+, Composer
- Coding standards: WordPress Coding Standards via PHPCS
- Static analysis: PHPStan (level 5)
- Tests: PHPUnit with WordPress test suite

Getting started

1. Fork and clone the repo.
2. Create a topic branch from main.
3. Install dependencies:
   - composer install
4. Run linters and tests:
   - composer lint
   - composer stan
   - composer test

Pull Request Guidelines

- One feature/fix per PR.
- Update docs where applicable.
- Ensure CI passes on PHP 7.4–8.3.

Release Process

- Bump version in plugin header and tag releases using semantic versioning.
- Update readme.txt stable tag.

