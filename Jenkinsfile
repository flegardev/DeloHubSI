pipeline {
    agent any

    options {
        buildDiscarder(logRotator(numToKeepStr: '20'))
        disableConcurrentBuilds()
        timeout(time: 45, unit: 'MINUTES')
        timestamps()
    }

    environment {
        COMPOSE_PROJECT_NAME = "delo-hub-jenkins-${BUILD_NUMBER}"
    }

    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }

        stage('Contracts and secrets') {
            steps {
                sh 'python3 scripts/validate_openapi.py --spec docs/openapi.json'
                sh 'python3 scripts/scan_secrets.py'
                sh 'python3 scripts/verify_immutable_refs.py'
                sh 'sh -n scripts/backup/postgres-backup.sh scripts/backup/postgres-restore.sh scripts/backup/postgres-restore-test.sh docker/php/entrypoint.sh docker/php/production-entrypoint.sh docker/node/entrypoint.sh docker/redis/production-entrypoint.sh'
                sh 'docker compose config --quiet'
                sh 'docker compose --env-file .env.production.example -f compose.production.yaml config --quiet'
            }
        }

        stage('Build quality images') {
            steps {
                sh 'docker compose build backend frontend'
            }
        }

        stage('Backend quality') {
            steps {
                sh '''
                  docker compose run --rm --no-deps \
                    -e RUN_APP_PREPARE=1 -e RUN_COMPOSER_INSTALL=1 \
                    -e RUN_MIGRATIONS=0 -e RUN_SEEDERS=0 \
                    backend sh -lc \
                    "composer validate --strict && composer quality && composer audit --locked --no-interaction"
                '''
            }
        }

        stage('Frontend quality') {
            steps {
                sh '''
                  docker compose run --rm --no-deps frontend sh -lc \
                    "npm run format:check && npm run lint && npm run typecheck && npm run test && npm run build && npm audit --audit-level=high"
                '''
            }
        }

        stage('Production images') {
            parallel {
                stage('Backend image') {
                    steps {
                        sh 'docker build --target production -f docker/php/Dockerfile -t delo-hub-si-backend:jenkins .'
                    }
                }
                stage('Web image') {
                    steps {
                        sh 'docker build --target production -f docker/nginx/Dockerfile -t delo-hub-si-web:jenkins .'
                    }
                }
            }
        }
    }

    post {
        always {
            sh 'docker compose down --volumes --remove-orphans || true'
        }
    }
}
