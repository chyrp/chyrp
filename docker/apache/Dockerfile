# Where Chyrp's files come from: "release" downloads the release named below;
# "checkout" copies them from a build context named chyrp-checkout, as
# docker/build.sh --checkout does to test code that isn't released yet.
ARG CHYRP_SOURCE=release

FROM php:8.6-apache-trixie AS base

# The PHP extensions Chyrp uses: mysqli (MySQL, MariaDB), pdo_pgsql (PostgreSQL),
# gd (thumbnails) and intl (dates in other languages). pdo_sqlite, curl, mbstring,
# dom, simplexml, zlib and opcache come with the base image.
RUN set -eux; \
	savedAptMark="$(apt-mark showmanual)"; \
	apt-get update; \
	apt-get install -y --no-install-recommends \
		libicu-dev \
		libjpeg62-turbo-dev \
		libpng-dev \
		libpq-dev \
	; \
	docker-php-ext-configure gd --with-jpeg; \
	docker-php-ext-install -j "$(nproc)" gd intl mysqli pdo_pgsql; \
	apt-mark auto '.*' > /dev/null; \
	apt-mark manual $savedAptMark; \
	extDir="$(php -r 'echo ini_get("extension_dir");')"; \
	ldd "$extDir"/*.so \
		| awk '/=>/ { so = $(NF-1); if (index(so, "/usr/local/") == 1) { next }; gsub("^/(usr/)?", "", so); printf "*%s\n", so }' \
		| sort -u \
		| xargs -r dpkg-query --search \
		| cut -d: -f1 \
		| sort -u \
		| xargs -rt apt-mark manual; \
	apt-get purge -y --auto-remove -o APT::AutoRemove::RecommendsImportant=false; \
	rm -rf /var/lib/apt/lists/*; \
	! { ldd "$extDir"/*.so | grep 'not found'; }; \
	php -m | grep -qix pdo_sqlite; \
	php -m | grep -qix 'zend opcache'; \
	err="$(php --version 3>&1 1>&2 2>&3)"; \
	[ -z "$err" ]

ENV PHP_MEMORY_LIMIT=256M
ENV PHP_UPLOAD_LIMIT=64M
COPY chyrp.ini $PHP_INI_DIR/conf.d/

RUN set -eux; \
	a2enmod headers remoteip rewrite; \
	{ \
		echo 'RemoteIPHeader X-Forwarded-For'; \
		echo 'RemoteIPInternalProxy 10.0.0.0/8'; \
		echo 'RemoteIPInternalProxy 172.16.0.0/12'; \
		echo 'RemoteIPInternalProxy 192.168.0.0/16'; \
		echo 'RemoteIPInternalProxy 169.254.0.0/16'; \
		echo 'RemoteIPInternalProxy 127.0.0.0/8'; \
	} > "$APACHE_CONFDIR/conf-available/remoteip.conf"; \
	a2enconf remoteip; \
	find /etc/apache2 -type f -name '*.conf' -exec sed -ri 's/([[:space:]]*LogFormat[[:space:]]+"[^"]*)%h([^"]*")/\1%a\2/g' '{}' +

FROM base AS release

ARG CHYRP_VERSION=2.22.0
ARG CHYRP_SHA256=d1842c641e1602f96678bd0292c48b693b9eee053be7e2104038ffe7e0cdcbdd
ENV CHYRP_VERSION=$CHYRP_VERSION

RUN set -eux; \
	curl -fsSL -o chyrp.tar.gz "https://github.com/chyrp/chyrp/releases/download/v${CHYRP_VERSION}/chyrp-${CHYRP_VERSION}.tar.gz"; \
	echo "$CHYRP_SHA256 *chyrp.tar.gz" | sha256sum -c -; \
	mkdir /usr/src/chyrp; \
	tar -xzf chyrp.tar.gz -C /usr/src/chyrp --strip-components=1 --no-same-owner; \
	rm chyrp.tar.gz; \
	grep -q "define('CHYRP_VERSION', '$CHYRP_VERSION')" /usr/src/chyrp/includes/common.php

FROM base AS checkout

COPY --from=chyrp-checkout . /usr/src/chyrp

FROM $CHYRP_SOURCE

RUN set -eux; \
	cd /usr/src/chyrp; \
	chmod -R u=rwX,go=rX .; \
	find . -type f | LC_ALL=C sort > /tmp/chyrp-files; \
	echo ./.chyrp-files >> /tmp/chyrp-files; \
	LC_ALL=C sort /tmp/chyrp-files > .chyrp-files; \
	rm /tmp/chyrp-files; \
	mkdir -p /var/www/db; \
	chown www-data:www-data /var/www/db

COPY docker-entrypoint.sh chyrp-install chyrp-upgrade /usr/local/bin/

VOLUME /var/www/html

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
