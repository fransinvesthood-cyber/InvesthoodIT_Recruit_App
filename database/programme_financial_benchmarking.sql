-- Programme Manager: financial forecasting and performance benchmarking
CREATE TABLE IF NOT EXISTS programme_budget_forecasts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  forecast_start DATE NOT NULL,
  forecast_end DATE NOT NULL,
  forecast_amount DECIMAL(14,2) NOT NULL,
  available_funding DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  forecast_basis VARCHAR(180) NOT NULL,
  assumptions TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_pm_forecast_programme_period (programme_id, forecast_start, forecast_end),
  CONSTRAINT fk_pm_forecast_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_performance_benchmarks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  review_period VARCHAR(80) NOT NULL,
  metric_name VARCHAR(160) NOT NULL,
  target_value DECIMAL(14,2) NOT NULL,
  actual_value DECIMAL(14,2) NOT NULL,
  benchmark_value DECIMAL(14,2) NOT NULL,
  unit_name VARCHAR(50) NOT NULL DEFAULT 'units',
  comparison_direction ENUM('higher','lower') NOT NULL DEFAULT 'higher',
  notes TEXT NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_pm_benchmark_programme_period (programme_id, review_period), KEY idx_pm_benchmark_metric (metric_name),
  CONSTRAINT fk_pm_benchmark_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
