package ma.lab14.springbackend.controller;

import jakarta.servlet.http.HttpServletRequest;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.http.HttpStatus;
import org.springframework.http.ResponseEntity;
import org.springframework.web.ErrorResponse;
import org.springframework.web.bind.annotation.ExceptionHandler;
import org.springframework.web.bind.annotation.RestControllerAdvice;

import java.time.Instant;
import java.util.Map;

/**
 * Journalise toute exception non gérée avec le marqueur "status=500",
 * afin que la requête LogQL de l'étape 15 la retrouve :
 *   {container_name="spring-backend"} |= "status=500"
 */
@RestControllerAdvice
public class GlobalExceptionHandler {

    private static final Logger log = LoggerFactory.getLogger(GlobalExceptionHandler.class);

    @ExceptionHandler(Exception.class)
    public ResponseEntity<Map<String, Object>> handle(Exception ex, HttpServletRequest request) {
        // Les erreurs "HTTP" de Spring (404 route inconnue, 405...) gardent leur propre statut
        if (ex instanceof ErrorResponse errorResponse) {
            int code = errorResponse.getStatusCode().value();
            log.warn("HTTP error method={} path={} status={}", request.getMethod(), request.getRequestURI(), code);
            return ResponseEntity.status(code).body(Map.of(
                    "timestamp", Instant.now().toString(),
                    "status", code,
                    "path", request.getRequestURI()
            ));
        }
        log.error("Unhandled exception method={} path={} status=500 exception={}",
                request.getMethod(), request.getRequestURI(), ex.getClass().getSimpleName(), ex);
        return ResponseEntity.status(HttpStatus.INTERNAL_SERVER_ERROR).body(Map.of(
                "timestamp", Instant.now().toString(),
                "status", 500,
                "error", ex.getClass().getSimpleName(),
                "path", request.getRequestURI()
        ));
    }
}
