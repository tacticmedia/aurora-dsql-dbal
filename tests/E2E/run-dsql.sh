#!/usr/bin/env bash
# Creates an Aurora DSQL cluster tagged Purpose=aurora-dsql-dbal-e2e, runs the e2e suite
# against it, and deletes the cluster on exit. Needs AWS credentials and AWS_REGION; see docs/testing.md.
set -euo pipefail
export AWS_PAGER=""

: "${AWS_REGION:?Set AWS_REGION to the region of the test cluster.}"

cluster_id=$(aws dsql create-cluster --no-deletion-protection-enabled \
    --tags Purpose=aurora-dsql-dbal-e2e --query identifier --output text)
trap 'aws dsql delete-cluster --identifier "$cluster_id" > /dev/null && echo "Deleted cluster $cluster_id"' EXIT
trap 'exit 1' INT TERM
echo "Created cluster $cluster_id"

for attempt in 1 2 3 4 5; do
    aws dsql wait cluster-active --identifier "$cluster_id" && break
    [[ $attempt -lt 5 ]] || { echo "Cluster $cluster_id is not active after 10 minutes." >&2; exit 1; }
done

endpoint=$(aws dsql get-cluster --identifier "$cluster_id" --query endpoint --output text)
# AsyncAws cannot read SSO profiles, so PHP gets the credentials the CLI resolved.
credentials=$(aws configure export-credentials --format env)

(
    eval "$credentials"
    unset AWS_PROFILE
    export AURORA_DSQL_DBAL_E2E_ENDPOINT="$endpoint"
    vendor/bin/phpunit --testsuite e2e "$@"
)
