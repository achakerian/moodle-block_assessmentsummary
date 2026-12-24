# The development Moodle: PHP version and Moodle branch come from compose.yaml (see .env.example).
ARG PHP_VERSION=8.3
FROM moodlehq/moodle-php-apache:${PHP_VERSION}
ARG MOODLE_BRANCH=MOODLE_405_STABLE

USER root
RUN apt-get update && apt-get install -y --no-install-recommends git unzip xz-utils \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN rm -rf /var/www/html \
    && install -d -o www-data -g www-data /var/www/html /var/www/moodledata /var/www/phpunitdata /var/www/behatdata
USER www-data
ENV HOME=/tmp COMPOSER_HOME=/tmp/composer
RUN git clone --depth 1 -b "${MOODLE_BRANCH}" https://github.com/moodle/moodle.git /var/www/html
WORKDIR /var/www/html
RUN composer install --no-interaction --prefer-dist && rm -rf /tmp/composer

# Node at the version Moodle asks for (.nvmrc: a version, or an LTS codename such as lts/jod),
# then Moodle's JavaScript tools (Grunt).
USER root
RUN set -eu; \
    n="$(tr -d 'v \n' < /var/www/html/.nvmrc)"; \
    case "$(dpkg --print-architecture)" in arm64) a=arm64;; *) a=x64;; esac; \
    case "$n" in \
      lts/*) v="$(curl -fsSL https://nodejs.org/dist/index.json | N="${n#lts/}" php -r '$j=json_decode(stream_get_contents(STDIN),true);foreach($j as $r){if(strtolower((string)$r["lts"])===getenv("N")){echo ltrim($r["version"],"v");break;}}')";; \
      *) v="$n";; \
    esac; \
    test -n "$v"; echo "Node $v"; \
    curl -fsSL "https://nodejs.org/dist/v${v}/node-v${v}-linux-${a}.tar.xz" | tar -xJ -C /usr/local --strip-components=1
USER www-data
RUN npm ci --no-audit --no-fund && npm cache clean --force

# Coding standards: Moodle's phpcs rules, kept outside the Moodle tree.
USER root
RUN install -d -o www-data -g www-data /opt/moodle-cs
USER www-data
RUN cd /opt/moodle-cs && echo "{}" > composer.json && composer config --no-plugins allow-plugins.dealerdirect/phpcodesniffer-composer-installer true \
    && composer require --no-interaction --dev moodlehq/moodle-cs && rm -rf /tmp/composer
COPY --chown=www-data:www-data config.php /var/www/html/config.php
# The base image's entrypoint must start as root.
USER root
ENV HOME=/root
