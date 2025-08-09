#!/usr/bin/env bash
# Usage: bin/wp-install-tests.sh <db-name> <db-user> <db-pass> <db-host> <wp-version>
set -eo pipefail

DB_NAME=$1
DB_USER=$2
DB_PASS=$3
DB_HOST=$4
WP_VERSION=${5-latest}
WP_TESTS_DIR=${WP_TESTS_DIR-/tmp/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR-/tmp/wordpress/}

install_wp() {
  if [ -d "$WP_CORE_DIR" ]; then
    return
  fi

  mkdir -p "$WP_CORE_DIR"

  if [ "$WP_VERSION" = 'latest' ]; then
    WP_TARBALL_URL="https://wordpress.org/latest.tar.gz"
  elif [ "$WP_VERSION" = 'previous' ]; then
    # Fetch the previous minor from API (fallback to latest if fails)
    WP_LATEST=$(curl -s https://api.wordpress.org/core/version-check/1.7/ | php -r '$j=json_decode(stream_get_contents(STDIN), true); echo $j["offers"][0]["current"];') || WP_LATEST="latest"
    WP_MAJOR_MINOR=$(echo "$WP_LATEST" | cut -d. -f1-2)
    PREV_MINOR=$(php -r '$v=getenv("WP_LATEST"); if (!$v) {exit(1);} $p=explode(".",$v); $p[count($p)-1]--; echo implode(".",$p);' WP_LATEST="$WP_LATEST") || PREV_MINOR="$WP_LATEST"
    WP_TARBALL_URL="https://wordpress.org/wordpress-$PREV_MINOR.tar.gz"
  else
    WP_TARBALL_URL="https://wordpress.org/wordpress-$WP_VERSION.tar.gz"
  fi

  curl -sSL "$WP_TARBALL_URL" | tar -xz -C /tmp
}

install_test_suite() {
  # portable in-place argument for both GNU sed and Mac OSX sed
  if [[ $(uname -s) == 'Darwin' ]]; then
    SED_INPLACE=(-i '')
  else
    SED_INPLACE=(-i)
  fi

  mkdir -p "$WP_TESTS_DIR"

  if [ ! -f "$WP_TESTS_DIR/includes/functions.php" ]; then
    # Download the WordPress test suite
    svn export --quiet https://develop.svn.wordpress.org/tags/$(php -r 'echo preg_replace("/\n/","",file_get_contents("/tmp/wordpress/wp-includes/version.php"));' 2>/dev/null)/tests/phpunit/includes "$WP_TESTS_DIR/includes" || true
    svn export --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/includes "$WP_TESTS_DIR/includes" || true
    svn export --quiet https://develop.svn.wordpress.org/trunk/tests/phpunit/data "$WP_TESTS_DIR/data" || true
  fi

  # Create wp-tests-config.php
  if [ ! -f wp-tests-config.php ]; then
    curl -s https://develop.svn.wordpress.org/trunk/wp-tests-config-sample.php > "$WP_TESTS_DIR/wp-tests-config.php"
    sed "s:dirname( __FILE__ ) . '/src/':dirname( __FILE__ ) . '/wordpress/':" "$WP_TESTS_DIR/wp-tests-config.php" "${SED_INPLACE[@]}"
    sed "s/youremptytestdbnamehere/$DB_NAME/" "${SED_INPLACE[@]}" "$WP_TESTS_DIR/wp-tests-config.php"
    sed "s/yourusernamehere/$DB_USER/" "${SED_INPLACE[@]}" "$WP_TESTS_DIR/wp-tests-config.php"
    sed "s/yourpasswordhere/$DB_PASS/" "${SED_INPLACE[@]}" "$WP_TESTS_DIR/wp-tests-config.php"
    sed "s|localhost|$DB_HOST|" "${SED_INPLACE[@]}" "$WP_TESTS_DIR/wp-tests-config.php"
  fi
}

install_db() {
  mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --silent || true
}

install_wp
install_test_suite
install_db

