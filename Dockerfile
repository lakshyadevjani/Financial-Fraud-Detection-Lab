FROM php:8.4-apache
WORKDIR /app
COPY FraudLab.php fraud.php security.php hosted_state.php hosted_bootstrap.php fraud.css ./
COPY fraud_model/model.json fraud_model/demo.json fraud_model/evaluation.json ./fraud_model/
COPY hosted/index.php hosted/health.php ./hosted/
# Only three public files; all original ledger, backup, test and model artifacts are outside the webroot.
COPY hosted/apache.conf /etc/apache2/sites-available/000-default.conf
RUN sed -i "s/Listen 80/Listen 10000/" /etc/apache2/ports.conf && cp fraud.css hosted/fraud.css && chmod -R a=rX /app \
    && printf 'display_errors=Off\nexpose_php=Off\npost_max_size=8K\nmax_execution_time=8\nmax_input_vars=20\nfile_uploads=Off\n' > /usr/local/etc/php/conf.d/hosted.ini
EXPOSE 10000
