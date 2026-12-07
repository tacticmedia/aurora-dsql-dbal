# Testing

## Commands

The following commands run the suites and the quality tools:

```bash
composer test                 # unit suite, the default PHPUnit suite
composer test:integration     # integration suite; first run: docker compose up -d --wait postgres
composer test:e2e             # e2e suite: creates, tests, and deletes an Aurora DSQL cluster; needs AWS credentials and AWS_REGION
composer stan                 # PHPStan level 8 over src and tests
composer cs                   # php-cs-fixer fix
composer rector               # rector
composer qa                   # rector, cs, stan, test in sequence
```

Run one test with `vendor/bin/phpunit tests/DsqlPlatformTest.php` or `vendor/bin/phpunit --filter testName`.

## Suites

| Suite | Directory | Needs |
| --- | --- | --- |
| `unit` | `tests/` | Nothing. `DsqlMiddlewareTest` selects the platform through the `serverVersion` parameter, without a connection. |
| `integration` | `tests/Integration` | The `postgres` service of `compose.yaml` on port 55442, and the `pdo_pgsql` extension. The test for the `pgsql` driver is skipped without the `pgsql` extension. |
| `e2e` | `tests/E2E` | An Aurora DSQL cluster and AWS credentials. |

The tests extend PHPUnit `TestCase`: the library has no Symfony kernel.

## Integration suite

`DsqlSchemaManagerTest` gives PostgreSQL the catalog shape of Aurora DSQL with plain SQL: a `sys` schema with an `oid` column, `INCLUDE` columns on each primary key and on two unique indexes, an identity column, and a `NOT VALID` foreign key. Each test drops and creates the schemas `public` and `sys`.

`AURORA_DSQL_DBAL_IT_PG_VERSION` selects the PostgreSQL image version, 18 by default:

```bash
AURORA_DSQL_DBAL_IT_PG_VERSION=19 docker compose up -d --wait postgres
```

## End-to-end suite

`tests/E2E/run-dsql.sh` creates an Aurora DSQL cluster tagged `Purpose=aurora-dsql-dbal-e2e`, runs the e2e suite against it, and deletes the cluster on exit, also when a test fails. The suite logs in as `admin` through `tacticmedia/rds-auth-middleware`, a development dependency. It creates a schema from `Schema::toSql()`, expects an empty schema diff, writes a row in a transaction with server-side prepared statements switched on by a driver option, reads rows with UUIDv7 primary keys in key order, and connects with the two middlewares in both orders.

The script needs AWS credentials and `AWS_REGION`. It resolves the credentials with the AWS CLI, so an SSO profile works:

```bash
AWS_PROFILE=sandbox AWS_REGION=ap-southeast-2 composer test:e2e
```

If a run stops before its cleanup, delete the clusters tagged `Purpose=aurora-dsql-dbal-e2e` by hand.

### IAM role

The role that runs the suite needs only the permission policy in `docs/github-actions-role.yaml`. It can create clusters only with the tag, and it can read, delete, and log in as `admin` to tagged clusters only. It can also create the Aurora DSQL service-linked role `AWSServiceRoleForAuroraDsql`, which the first cluster in an account creates.

### GitHub Actions

The `e2e` job in `.github/workflows/ci.yml` runs on every push when the repository variable `AWS_E2E_ROLE_ARN` is set, once for each DBAL major. It runs in the `aws-sandbox` environment and assumes the role through GitHub OIDC. Set up the following:

1. Deploy the CloudFormation template `docs/github-actions-role.yaml` in the region of the test clusters. It creates the role, and the IAM OIDC identity provider `token.actions.githubusercontent.com` with the audience `sts.amazonaws.com`. An account can have only one provider for that URL: if it exists, pass its ARN in the `GitHubOidcProviderArn` parameter. The `RoleName` parameter defaults to `aurora-dsql-dbal-e2e`. The commands below read the owner and repository IDs from the GitHub API, deploy the stack, and print its outputs:

    ```bash
    export AWS_PROFILE=sandbox AWS_REGION=ap-southeast-2
    repository=$(curl -fsS https://api.github.com/repos/tacticmedia/aurora-dsql-dbal)
    aws cloudformation deploy --stack-name aurora-dsql-dbal-e2e \
        --template-file docs/github-actions-role.yaml --capabilities CAPABILITY_NAMED_IAM \
        --parameter-overrides "GitHubOwnerId=$(jq .owner.id <<< "$repository")" "GitHubRepositoryId=$(jq .id <<< "$repository")"
    aws cloudformation describe-stacks --stack-name aurora-dsql-dbal-e2e --query 'Stacks[0].Outputs'
    ```

2. In the GitHub repository, set the repository variables `AWS_E2E_ROLE_ARN` and `AWS_E2E_REGION` to the stack outputs `RoleArn` and `Region`. Do not set them on the `aws-sandbox` environment: GitHub evaluates the job's `if` condition before the job enters the environment, so the condition sees an empty `AWS_E2E_ROLE_ARN` and skips the job. The first run creates the `aws-sandbox` environment. Do not limit its deployment branches: the job runs on every push, and a job on a branch that the environment refuses fails.

The trust policy accepts only jobs in the `aws-sandbox` environment of this repository. Its `sub` condition is `repo:tacticmedia@{owner-id}/aurora-dsql-dbal@{repo-id}:environment:aws-sandbox`, the immutable format that GitHub uses for repositories created, renamed, or transferred after 15 July 2026.

## CI

`.github/workflows/ci.yml` has three jobs:

- `tests`: unit suite and PHPStan on PHP 8.3 to 8.6, with the lowest and the highest dependency versions, on DBAL `^3.10` and `^4.1`.
- `integration`: integration suite on PHP 8.3 with PostgreSQL 18 and 19, on both DBAL majors.
- `e2e`: end-to-end suite on PHP 8.3, on both DBAL majors. Each run creates one cluster.
