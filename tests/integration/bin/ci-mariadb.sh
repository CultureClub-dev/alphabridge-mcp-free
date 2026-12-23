#!/usr/bin/env bash
# The database of the CI jobs integration and mutation, on 127.0.0.1:3306.
# As a service of the job its image came from one registry only: its three
# tries end within seconds, and public.ecr.aws turns a runner whose address
# used up its share away each time («Data limit exceeded»). Here each try asks
# another registry for the same official image.
set -euo pipefail

name=ab-it-mariadb
image=
for from in public.ecr.aws/docker/library mirror.gcr.io/library docker.io/library; do
	if docker pull --quiet "$from/mariadb:11.4"; then
		image="$from/mariadb:11.4"
		break
	fi
	sleep 5
done
if [ -z "$image" ]; then
	echo '::error::The image mariadb:11.4 could not be loaded in three tries.'
	exit 1
fi

docker run --detach --name "$name" --publish 127.0.0.1:3306:3306 \
	--env MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 --env MARIADB_DATABASE=ab_it \
	--health-cmd='healthcheck.sh --connect --innodb_initialized' \
	--health-interval=5s --health-timeout=5s --health-retries=30 "$image"
for _ in $(seq 90); do
	if [ healthy = "$(docker inspect --format '{{.State.Health.Status}}' "$name")" ]; then
		exit 0
	fi
	sleep 2
done
docker logs --tail 50 "$name" || true
echo '::error::MariaDB was not ready within three minutes.'
exit 1
