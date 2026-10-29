.PHONY: test-unit test-integration phpstan

test-unit:
	docker compose exec shopware vendor/bin/phpunit --configuration custom/plugins/nlxNeosContent/phpunit.xml.dist

test-integration:
	docker compose exec shopware vendor/bin/phpunit --configuration custom/plugins/nlxNeosContent/phpunit.integration.xml.dist

phpstan:
	docker compose run --rm phpstan vendor/bin/phpstan --configuration=phpstan.neon.dist --memory-limit=-1
