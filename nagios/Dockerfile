FROM jasonrivers/nagios:latest

# Install MySQL client and Nagios monitoring plugins
RUN apt-get update && \
    apt-get install -y \
        default-mysql-client \
        monitoring-plugins && \
    rm -rf /var/lib/apt/lists/*

# Create symlinks for plugins (monitoring-plugins installs to /usr/lib/nagios/plugins/)
RUN ln -sf /usr/lib/nagios/plugins/* /opt/nagios/libexec/

# Створюємо папку для кастомних об'єктів (не перезаписуємо стандартні!)
RUN mkdir -p /opt/nagios/etc/objects/custom

# Копіюємо НАШІ конфігурації в окрему папку
COPY objects/commands.cfg /opt/nagios/etc/objects/custom/commands.cfg
COPY objects/hosts.cfg /opt/nagios/etc/objects/custom/hosts.cfg
COPY objects/services.cfg /opt/nagios/etc/objects/custom/services.cfg

# Копіюємо кастомні плагіни ПРЯМО в libexec (де Nagios їх шукає)
COPY plugins/ /opt/nagios/libexec/
RUN chmod +x /opt/nagios/libexec/*.sh

# Включаємо наші конфігурації
RUN echo "" >> /opt/nagios/etc/nagios.cfg && \
    echo "# Custom LAMP monitoring objects" >> /opt/nagios/etc/nagios.cfg && \
    echo "cfg_file=/opt/nagios/etc/objects/custom/commands.cfg" >> /opt/nagios/etc/nagios.cfg && \
    echo "cfg_file=/opt/nagios/etc/objects/custom/hosts.cfg" >> /opt/nagios/etc/nagios.cfg && \
    echo "cfg_file=/opt/nagios/etc/objects/custom/services.cfg" >> /opt/nagios/etc/nagios.cfg && \
    echo "cfg_file=/opt/nagiosgraph/etc/nagiosgraph-commands.cfg" >> /opt/nagios/etc/nagios.cfg && \
    echo "" >> /opt/nagios/etc/nagios.cfg && \
    echo "process_performance_data=1" >> /opt/nagios/etc/nagios.cfg && \
    echo "service_perfdata_file=/opt/nagios/var/perfdata.log" >> /opt/nagios/etc/nagios.cfg && \
    echo 'service_perfdata_file_template=$LASTSERVICECHECK$||$HOSTNAME$||$SERVICEDESC$||$SERVICEOUTPUT$||$SERVICEPERFDATA$' >> /opt/nagios/etc/nagios.cfg && \
    echo "service_perfdata_file_mode=a" >> /opt/nagios/etc/nagios.cfg && \
    echo "service_perfdata_file_processing_interval=10" >> /opt/nagios/etc/nagios.cfg && \
    echo "service_perfdata_file_processing_command=process-service-perfdata" >> /opt/nagios/etc/nagios.cfg 

# Встановлюємо пароль
RUN htpasswd -bc /opt/nagios/etc/htpasswd.users nagiosadmin nagiosadmin