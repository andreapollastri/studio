[Unit]
Description=Messenger worker __NAME__
After=network.target mariadb.service postgresql.service redis-server.service

[Service]
Type=simple
User=__USER__
Group=__USER__
WorkingDirectory=__APP_DIR__
ExecStart=/usr/bin/__PHP__ -d date.timezone=__TIMEZONE__ bin/console messenger:consume __QUEUE__ --time-limit=3600 --memory-limit=192M --no-interaction
Restart=always
RestartSec=5
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
