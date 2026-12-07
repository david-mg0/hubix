CREATE TABLE public.auditoria (
    id uuid NOT NULL,
    actor_usuario_id uuid,
    accion character varying NOT NULL,
    entidad character varying NOT NULL,
    entidad_id uuid,
    detalle character varying,
    creado_en timestamp with time zone DEFAULT now() NOT NULL
);


ALTER TABLE public.auditoria OWNER TO nexora;

--
-- Name: calificacion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.calificacion (
    id uuid NOT NULL,
    servicio_id uuid NOT NULL,
    lado public.ladocalificacion NOT NULL,
    valor numeric(2,1) NOT NULL,
    comentario character varying,
    es_automatica boolean NOT NULL
);


ALTER TABLE public.calificacion OWNER TO nexora;

--
-- Name: categoria_servicio; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.equipo_computo (
    id uuid NOT NULL,
    perfil_cliente_id uuid NOT NULL,
    nombre character varying NOT NULL,
    estado public.estadoequipocomputo NOT NULL,
    tipo public.tipoequipocomputo NOT NULL,
    marca character varying,
    modelo character varying
);


ALTER TABLE public.equipo_computo OWNER TO nexora;

--
-- Name: evidencia; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.evidencia (
    id uuid NOT NULL,
    solicitud_id uuid,
    historial_servicio_id uuid,
    url character varying NOT NULL,
    public_id character varying,
    orden integer NOT NULL,
    CONSTRAINT evidencia_un_dueno CHECK (((((solicitud_id IS NOT NULL))::integer + ((historial_servicio_id IS NOT NULL))::integer) = 1))
);


ALTER TABLE public.evidencia OWNER TO nexora;

--
-- Name: historial_servicio; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.historial_servicio (
    id uuid NOT NULL,
    servicio_id uuid NOT NULL,
    tecnico_usuario_id uuid NOT NULL,
    descripcion character varying NOT NULL,
    tipo public.tipohistorial NOT NULL,
    detalle_pieza character varying,
    fecha timestamp with time zone NOT NULL
);


ALTER TABLE public.historial_servicio OWNER TO nexora;

--
-- Name: participacion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.participacion (
    id uuid NOT NULL,
    solicitud_id uuid NOT NULL,
    perfil_proveedor_id uuid NOT NULL,
    estado public.estadoparticipacion NOT NULL,
    aceptada_en timestamp with time zone
);


ALTER TABLE public.participacion OWNER TO nexora;

--
-- Name: perfil_cliente; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.perfil_cliente (
    id uuid NOT NULL,
    tipo public.tipoperfilcliente NOT NULL,
    nombre_comercial character varying,
    bloqueado boolean NOT NULL,
    conteo_marcas integer NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    advertencias_ciclo integer NOT NULL
);


ALTER TABLE public.perfil_cliente OWNER TO nexora;

--
-- Name: perfil_proveedor; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.perfil_proveedor (
    id uuid NOT NULL,
    tipo public.tipoperfilproveedor NOT NULL,
    nombre_comercial character varying NOT NULL,
    descripcion character varying NOT NULL,
    bloqueado boolean NOT NULL,
    conteo_marcas integer NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    advertencias_ciclo integer NOT NULL
);


ALTER TABLE public.perfil_proveedor OWNER TO nexora;

--
-- Name: perfil_proveedor_categoria; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.perfil_proveedor_categoria (
    perfil_proveedor_id uuid NOT NULL,
    categoria_id uuid NOT NULL
);


ALTER TABLE public.perfil_proveedor_categoria OWNER TO nexora;

--
-- Name: perfil_proveedor_intencion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.perfil_proveedor_intencion (
    perfil_proveedor_id uuid NOT NULL,
    intencion character varying NOT NULL
);


ALTER TABLE public.perfil_proveedor_intencion OWNER TO nexora;

--
-- Name: perfil_proveedor_razon; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.perfil_proveedor_razon (
    perfil_proveedor_id uuid NOT NULL,
    intencion character varying NOT NULL,
    razon character varying NOT NULL
);


ALTER TABLE public.perfil_proveedor_razon OWNER TO nexora;

--
-- Name: reclamacion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.reclamacion (
    id uuid NOT NULL,
    servicio_id uuid NOT NULL,
    reclamante_usuario_id uuid NOT NULL,
    categoria public.categoriareclamacion NOT NULL,
    motivo character varying NOT NULL,
    estado public.estadoreclamacion NOT NULL,
    creada_en timestamp with time zone DEFAULT now() NOT NULL,
    cerrada_en timestamp with time zone
);


ALTER TABLE public.reclamacion OWNER TO nexora;

--
-- Name: reporte; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.reporte (
    id uuid NOT NULL,
    perfil_cliente_id uuid,
    perfil_proveedor_id uuid,
    accion character varying NOT NULL,
    metrica character varying NOT NULL,
    valor character varying NOT NULL,
    fecha timestamp with time zone NOT NULL,
    CONSTRAINT reporte_un_perfil CHECK (((((perfil_cliente_id IS NOT NULL))::integer + ((perfil_proveedor_id IS NOT NULL))::integer) = 1))
);


ALTER TABLE public.reporte OWNER TO nexora;

--
-- Name: sancion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.sancion (
    id uuid NOT NULL,
    tipo public.tipomarca NOT NULL,
    perfil_cliente_id uuid,
    perfil_proveedor_id uuid,
    creada_en timestamp with time zone DEFAULT now() NOT NULL,
    codigo public.codigomarca NOT NULL,
    descripcion character varying NOT NULL,
    servicio_id uuid,
    reclamacion_id uuid,
    CONSTRAINT sancion_un_perfil CHECK (((((perfil_cliente_id IS NOT NULL))::integer + ((perfil_proveedor_id IS NOT NULL))::integer) = 1))
);


ALTER TABLE public.sancion OWNER TO nexora;

--
-- Name: servicio; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.servicio (
    id uuid NOT NULL,
    solicitud_id uuid NOT NULL,
    cotizacion_id uuid NOT NULL,
    perfil_proveedor_id uuid NOT NULL,
    tecnico_usuario_id uuid,
    estado public.estadoservicio NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL
);


ALTER TABLE public.servicio OWNER TO nexora;

--
-- Name: solicitud; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.solicitud (
    id uuid NOT NULL,
    perfil_cliente_id uuid NOT NULL,
    categoria_id uuid NOT NULL,
    dirigida_a_perfil_proveedor_id uuid,
    titulo character varying NOT NULL,
    descripcion character varying NOT NULL,
    estado public.estadosolicitud NOT NULL,
    datos_cerrados boolean NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    clasificacion_pendiente boolean NOT NULL,
    sintoma character varying,
    intencion character varying NOT NULL
);


ALTER TABLE public.solicitud OWNER TO nexora;

--
-- Name: solicitud_equipo; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.tarifa_tramo (
    id uuid NOT NULL,
    costo_desde_mxn numeric(12,2) NOT NULL,
    costo_hasta_mxn numeric(12,2),
    porcentaje numeric(5,2) NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT tarifa_tramo_desde CHECK ((costo_desde_mxn >= (0)::numeric)),
    CONSTRAINT tarifa_tramo_porcentaje CHECK (((porcentaje >= (0)::numeric) AND (porcentaje <= (100)::numeric))),
    CONSTRAINT tarifa_tramo_rango CHECK (((costo_hasta_mxn IS NULL) OR (costo_hasta_mxn >= costo_desde_mxn)))
);


ALTER TABLE public.tarifa_tramo OWNER TO nexora;

--
-- Name: token_recuperacion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.token_recuperacion (
    id uuid NOT NULL,
    usuario_id uuid NOT NULL,
    token_hash character varying NOT NULL,
    expira_en timestamp with time zone NOT NULL,
    usado boolean NOT NULL
);


ALTER TABLE public.token_recuperacion OWNER TO nexora;

--
-- Name: ubicacion; Type: TABLE; Schema: public; Owner: nexora
--
---
CREATE TABLE public.ubicacion (
    id uuid NOT NULL,
    calle_numero character varying NOT NULL,
    colonia character varying NOT NULL,
    ciudad character varying NOT NULL,
    estado character varying NOT NULL,
    codigo_postal character varying NOT NULL,
    perfil_cliente_id uuid,
    perfil_proveedor_id uuid,
    solicitud_id uuid,
    latitud numeric(9,6),
    longitud numeric(10,6),
    CONSTRAINT ubicacion_coords_validas CHECK ((((latitud IS NULL) AND (longitud IS NULL)) OR ((latitud IS NOT NULL) AND (longitud IS NOT NULL) AND ((latitud >= ('-90'::integer)::numeric) AND (latitud <= (90)::numeric)) AND ((longitud >= ('-180'::integer)::numeric) AND (longitud <= (180)::numeric))))),
    CONSTRAINT ubicacion_un_dueno CHECK ((((((perfil_cliente_id IS NOT NULL))::integer + ((perfil_proveedor_id IS NOT NULL))::integer) + ((solicitud_id IS NOT NULL))::integer) = 1))
);


ALTER TABLE public.ubicacion OWNER TO nexora;

--
-- Name: usuario; Type: TABLE; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.auditoria
    ADD CONSTRAINT auditoria_pkey PRIMARY KEY (id);


--
-- Name: calificacion calificacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.calificacion
    ADD CONSTRAINT calificacion_pkey PRIMARY KEY (id);


--
-- Name: calificacion calificacion_unica_por_lado; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.calificacion
    ADD CONSTRAINT calificacion_unica_por_lado UNIQUE (servicio_id, lado);


--
-- Name: categoria_servicio categoria_servicio_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.cotizacion
    ADD CONSTRAINT cotizacion_participacion_id_key UNIQUE (participacion_id);


--
-- Name: cotizacion cotizacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.cotizacion
    ADD CONSTRAINT cotizacion_pkey PRIMARY KEY (id);


--
-- Name: cotizacion cotizacion_unica; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.equipo_computo
    ADD CONSTRAINT equipo_computo_pkey PRIMARY KEY (id);


--
-- Name: evidencia evidencia_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.evidencia
    ADD CONSTRAINT evidencia_pkey PRIMARY KEY (id);


--
-- Name: historial_servicio historial_servicio_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.historial_servicio
    ADD CONSTRAINT historial_servicio_pkey PRIMARY KEY (id);


--
-- Name: historial_servicio historial_servicio_servicio_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.historial_servicio
    ADD CONSTRAINT historial_servicio_servicio_id_key UNIQUE (servicio_id);


--
-- Name: participacion participacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.participacion
    ADD CONSTRAINT participacion_pkey PRIMARY KEY (id);


--
-- Name: participacion participacion_unica; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.participacion
    ADD CONSTRAINT participacion_unica UNIQUE (solicitud_id, perfil_proveedor_id);


--
-- Name: perfil_cliente perfil_cliente_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_cliente
    ADD CONSTRAINT perfil_cliente_pkey PRIMARY KEY (id);


--
-- Name: perfil_proveedor_categoria perfil_proveedor_categoria_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_categoria
    ADD CONSTRAINT perfil_proveedor_categoria_pkey PRIMARY KEY (perfil_proveedor_id, categoria_id);


--
-- Name: perfil_proveedor_intencion perfil_proveedor_intencion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_intencion
    ADD CONSTRAINT perfil_proveedor_intencion_pkey PRIMARY KEY (perfil_proveedor_id, intencion);


--
-- Name: perfil_proveedor perfil_proveedor_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor
    ADD CONSTRAINT perfil_proveedor_pkey PRIMARY KEY (id);


--
-- Name: perfil_proveedor_razon perfil_proveedor_razon_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_razon
    ADD CONSTRAINT perfil_proveedor_razon_pkey PRIMARY KEY (perfil_proveedor_id, intencion, razon);


--
-- Name: reclamacion reclamacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reclamacion
    ADD CONSTRAINT reclamacion_pkey PRIMARY KEY (id);


--
-- Name: reporte reporte_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reporte
    ADD CONSTRAINT reporte_pkey PRIMARY KEY (id);


--
-- Name: sancion sancion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.sancion
    ADD CONSTRAINT sancion_pkey PRIMARY KEY (id);


--
-- Name: servicio servicio_cotizacion_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_cotizacion_id_key UNIQUE (cotizacion_id);


--
-- Name: servicio servicio_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_pkey PRIMARY KEY (id);


--
-- Name: servicio servicio_solicitud_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_solicitud_id_key UNIQUE (solicitud_id);


--
-- Name: solicitud_equipo solicitud_equipo_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud_equipo
    ADD CONSTRAINT solicitud_equipo_pkey PRIMARY KEY (solicitud_id, equipo_id);


--
-- Name: solicitud solicitud_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.tarifa_tramo
    ADD CONSTRAINT tarifa_tramo_desde_unico UNIQUE (costo_desde_mxn);


--
-- Name: tarifa_tramo tarifa_tramo_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.tarifa_tramo
    ADD CONSTRAINT tarifa_tramo_pkey PRIMARY KEY (id);


--
-- Name: token_recuperacion token_recuperacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.token_recuperacion
    ADD CONSTRAINT token_recuperacion_pkey PRIMARY KEY (id);


--
-- Name: ubicacion ubicacion_perfil_cliente_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_perfil_cliente_id_key UNIQUE (perfil_cliente_id);


--
-- Name: ubicacion ubicacion_perfil_proveedor_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_perfil_proveedor_id_key UNIQUE (perfil_proveedor_id);


--
-- Name: ubicacion ubicacion_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_pkey PRIMARY KEY (id);


--
-- Name: ubicacion ubicacion_solicitud_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_solicitud_id_key UNIQUE (solicitud_id);


--
-- Name: usuario usuario_perfil_cliente_id_key; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT usuario_perfil_cliente_id_key UNIQUE (perfil_cliente_id);


--
-- Name: usuario usuario_pkey; Type: CONSTRAINT; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_auditoria_actor_usuario_id ON public.auditoria USING btree (actor_usuario_id);


--
-- Name: ix_calificacion_servicio_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_calificacion_servicio_id ON public.calificacion USING btree (servicio_id);


--
-- Name: ix_categoria_servicio_nombre; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_cotizacion_perfil_proveedor_id ON public.cotizacion USING btree (perfil_proveedor_id);


--
-- Name: ix_cotizacion_solicitud_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_equipo_computo_perfil_cliente_id ON public.equipo_computo USING btree (perfil_cliente_id);


--
-- Name: ix_evidencia_historial_servicio_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_evidencia_historial_servicio_id ON public.evidencia USING btree (historial_servicio_id);


--
-- Name: ix_evidencia_solicitud_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_evidencia_solicitud_id ON public.evidencia USING btree (solicitud_id);


--
-- Name: ix_participacion_perfil_proveedor_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_participacion_perfil_proveedor_id ON public.participacion USING btree (perfil_proveedor_id);


--
-- Name: ix_participacion_solicitud_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_participacion_solicitud_id ON public.participacion USING btree (solicitud_id);


--
-- Name: ix_reclamacion_reclamante_usuario_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_reclamacion_reclamante_usuario_id ON public.reclamacion USING btree (reclamante_usuario_id);


--
-- Name: ix_reclamacion_servicio_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_reclamacion_servicio_id ON public.reclamacion USING btree (servicio_id);


--
-- Name: ix_reporte_perfil_cliente_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_reporte_perfil_cliente_id ON public.reporte USING btree (perfil_cliente_id);


--
-- Name: ix_reporte_perfil_proveedor_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_reporte_perfil_proveedor_id ON public.reporte USING btree (perfil_proveedor_id);


--
-- Name: ix_sancion_perfil_cliente_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_sancion_perfil_cliente_id ON public.sancion USING btree (perfil_cliente_id);


--
-- Name: ix_sancion_perfil_proveedor_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_sancion_perfil_proveedor_id ON public.sancion USING btree (perfil_proveedor_id);


--
-- Name: ix_sancion_reclamacion_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_sancion_reclamacion_id ON public.sancion USING btree (reclamacion_id);


--
-- Name: ix_sancion_servicio_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_sancion_servicio_id ON public.sancion USING btree (servicio_id);


--
-- Name: ix_servicio_perfil_proveedor_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_servicio_perfil_proveedor_id ON public.servicio USING btree (perfil_proveedor_id);


--
-- Name: ix_solicitud_equipo_equipo_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_solicitud_equipo_equipo_id ON public.solicitud_equipo USING btree (equipo_id);


--
-- Name: ix_solicitud_perfil_cliente_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_token_recuperacion_usuario_id ON public.token_recuperacion USING btree (usuario_id);


--
-- Name: ix_usuario_correo; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE UNIQUE INDEX ix_usuario_correo ON public.usuario USING btree (correo);


--
-- Name: ix_usuario_perfil_proveedor_id; Type: INDEX; Schema: public; Owner: nexora
--
---
CREATE INDEX ix_usuario_perfil_proveedor_id ON public.usuario USING btree (perfil_proveedor_id);


--
-- Name: usuario_negocio_un_usuario; Type: INDEX; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.auditoria
    ADD CONSTRAINT auditoria_actor_usuario_id_fkey FOREIGN KEY (actor_usuario_id) REFERENCES public.usuario(id);


--
-- Name: calificacion calificacion_servicio_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.cotizacion
    ADD CONSTRAINT cotizacion_participacion_id_fkey FOREIGN KEY (participacion_id) REFERENCES public.participacion(id);


--
-- Name: cotizacion cotizacion_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.cotizacion
    ADD CONSTRAINT cotizacion_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: cotizacion cotizacion_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.equipo_computo
    ADD CONSTRAINT equipo_computo_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: evidencia evidencia_historial_servicio_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.evidencia
    ADD CONSTRAINT evidencia_historial_servicio_id_fkey FOREIGN KEY (historial_servicio_id) REFERENCES public.historial_servicio(id);


--
-- Name: evidencia evidencia_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.evidencia
    ADD CONSTRAINT evidencia_solicitud_id_fkey FOREIGN KEY (solicitud_id) REFERENCES public.solicitud(id);


--
-- Name: historial_servicio historial_servicio_servicio_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.historial_servicio
    ADD CONSTRAINT historial_servicio_servicio_id_fkey FOREIGN KEY (servicio_id) REFERENCES public.servicio(id);


--
-- Name: historial_servicio historial_servicio_tecnico_usuario_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.historial_servicio
    ADD CONSTRAINT historial_servicio_tecnico_usuario_id_fkey FOREIGN KEY (tecnico_usuario_id) REFERENCES public.usuario(id);


--
-- Name: participacion participacion_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.participacion
    ADD CONSTRAINT participacion_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: participacion participacion_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.participacion
    ADD CONSTRAINT participacion_solicitud_id_fkey FOREIGN KEY (solicitud_id) REFERENCES public.solicitud(id);


--
-- Name: perfil_proveedor_categoria perfil_proveedor_categoria_categoria_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_categoria
    ADD CONSTRAINT perfil_proveedor_categoria_categoria_id_fkey FOREIGN KEY (categoria_id) REFERENCES public.categoria_servicio(id);


--
-- Name: perfil_proveedor_categoria perfil_proveedor_categoria_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_categoria
    ADD CONSTRAINT perfil_proveedor_categoria_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: perfil_proveedor_intencion perfil_proveedor_intencion_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_intencion
    ADD CONSTRAINT perfil_proveedor_intencion_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: perfil_proveedor_razon perfil_proveedor_razon_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.perfil_proveedor_razon
    ADD CONSTRAINT perfil_proveedor_razon_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: reclamacion reclamacion_reclamante_usuario_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reclamacion
    ADD CONSTRAINT reclamacion_reclamante_usuario_id_fkey FOREIGN KEY (reclamante_usuario_id) REFERENCES public.usuario(id);


--
-- Name: reclamacion reclamacion_servicio_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reclamacion
    ADD CONSTRAINT reclamacion_servicio_id_fkey FOREIGN KEY (servicio_id) REFERENCES public.servicio(id);


--
-- Name: reporte reporte_perfil_cliente_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reporte
    ADD CONSTRAINT reporte_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: reporte reporte_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.reporte
    ADD CONSTRAINT reporte_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: sancion sancion_perfil_cliente_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.sancion
    ADD CONSTRAINT sancion_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: sancion sancion_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.sancion
    ADD CONSTRAINT sancion_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: sancion sancion_reclamacion_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.sancion
    ADD CONSTRAINT sancion_reclamacion_id_fkey FOREIGN KEY (reclamacion_id) REFERENCES public.reclamacion(id);


--
-- Name: sancion sancion_servicio_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.sancion
    ADD CONSTRAINT sancion_servicio_id_fkey FOREIGN KEY (servicio_id) REFERENCES public.servicio(id);


--
-- Name: servicio servicio_cotizacion_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_cotizacion_id_fkey FOREIGN KEY (cotizacion_id) REFERENCES public.cotizacion(id);


--
-- Name: servicio servicio_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: servicio servicio_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_solicitud_id_fkey FOREIGN KEY (solicitud_id) REFERENCES public.solicitud(id);


--
-- Name: servicio servicio_tecnico_usuario_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.servicio
    ADD CONSTRAINT servicio_tecnico_usuario_id_fkey FOREIGN KEY (tecnico_usuario_id) REFERENCES public.usuario(id);


--
-- Name: solicitud solicitud_categoria_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT solicitud_categoria_id_fkey FOREIGN KEY (categoria_id) REFERENCES public.categoria_servicio(id);


--
-- Name: solicitud solicitud_dirigida_a_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT solicitud_dirigida_a_perfil_proveedor_id_fkey FOREIGN KEY (dirigida_a_perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: solicitud_equipo solicitud_equipo_equipo_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud_equipo
    ADD CONSTRAINT solicitud_equipo_equipo_id_fkey FOREIGN KEY (equipo_id) REFERENCES public.equipo_computo(id);


--
-- Name: solicitud_equipo solicitud_equipo_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud_equipo
    ADD CONSTRAINT solicitud_equipo_solicitud_id_fkey FOREIGN KEY (solicitud_id) REFERENCES public.solicitud(id);


--
-- Name: solicitud solicitud_perfil_cliente_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.solicitud
    ADD CONSTRAINT solicitud_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: token_recuperacion token_recuperacion_usuario_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.token_recuperacion
    ADD CONSTRAINT token_recuperacion_usuario_id_fkey FOREIGN KEY (usuario_id) REFERENCES public.usuario(id);


--
-- Name: ubicacion ubicacion_perfil_cliente_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: ubicacion ubicacion_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- Name: ubicacion ubicacion_solicitud_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.ubicacion
    ADD CONSTRAINT ubicacion_solicitud_id_fkey FOREIGN KEY (solicitud_id) REFERENCES public.solicitud(id);


--
-- Name: usuario usuario_perfil_cliente_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT usuario_perfil_cliente_id_fkey FOREIGN KEY (perfil_cliente_id) REFERENCES public.perfil_cliente(id);


--
-- Name: usuario usuario_perfil_proveedor_id_fkey; Type: FK CONSTRAINT; Schema: public; Owner: nexora
--
---
ALTER TABLE ONLY public.usuario
    ADD CONSTRAINT usuario_perfil_proveedor_id_fkey FOREIGN KEY (perfil_proveedor_id) REFERENCES public.perfil_proveedor(id);


--
-- PostgreSQL database dump complete
--

\unrestrict 7RI1kwtjlOCzXB7BccavwYc5apM8MF6Ugf3gAYCVfECviw76eAP4t2V5Y3LmtpX
---
