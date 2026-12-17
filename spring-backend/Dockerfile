# ---------- Build ----------
FROM maven:3.9-eclipse-temurin-17 AS build
WORKDIR /build
COPY pom.xml .
RUN mvn -q -B dependency:go-offline
COPY src ./src
RUN mvn -q -B package -DskipTests

# ---------- Runtime ----------
FROM eclipse-temurin:17-jre
WORKDIR /app

# Étape 16 : agent OpenTelemetry Java (instrumentation automatique -> traces vers Tempo)
ADD https://github.com/open-telemetry/opentelemetry-java-instrumentation/releases/download/v2.10.0/opentelemetry-javaagent.jar /otel/opentelemetry-javaagent.jar

COPY --from=build /build/target/spring-backend.jar app.jar

# Heap limité à 256 Mo pour pouvoir tester l'alerte mémoire (exercice 2)
ENV JAVA_OPTS="-Xms128m -Xmx256m"

EXPOSE 8080
ENTRYPOINT ["sh", "-c", "java $JAVA_OPTS -javaagent:/otel/opentelemetry-javaagent.jar -jar /app/app.jar"]
